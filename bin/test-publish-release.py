#!/usr/bin/env python3
"""Exercise the real publisher against a local gh double; no GitHub writes."""
import hashlib
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

FAKE_GH = r'''#!/usr/bin/env python3
import json, os, pathlib, shutil, sys
root = pathlib.Path(os.environ['PUBLISH_FIXTURE'])
args = sys.argv[1:]
with (root / 'calls').open('a') as log:
    log.write(json.dumps(args) + '\n')
state = (root / 'state').read_text()
if args[0] == 'api':
    if state == 'api-error': sys.exit(1)
    if '/assets?' in args[2]:
        print('\n'.join(p.name for p in (root / 'remote').iterdir()))
    elif state != 'absent':
        print('123\t' + ('true' if state == 'draft' else 'false'))
elif args[1] == 'download':
    name = args[args.index('--pattern') + 1]
    target = pathlib.Path(args[args.index('--dir') + 1])
    shutil.copyfile(root / 'remote' / name, target / name)
elif args[1] == 'create':
    assert state == 'absent'
    (root / 'state').write_text('draft')
elif args[1] == 'upload':
    assert state == 'draft'
    assert '--clobber' not in args
    source = pathlib.Path(args[3])
    target = root / 'remote' / source.name
    assert not target.exists()
    shutil.copyfile(source, target)
elif args[1] == 'edit':
    assert state == 'draft'
    (root / 'state').write_text('published')
else:
    raise AssertionError(args)
'''


class PublisherTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        (self.root / 'remote').mkdir()
        (self.root / 'dist').mkdir()
        (self.root / 'state').write_text('absent')
        (self.root / 'calls').write_text('')
        gh = self.root / 'gh'
        gh.write_text(FAKE_GH)
        gh.chmod(0o755)
        self.version = '0.3.3'
        self.assets = ['aauth-0.3.3.zip', 'aauth-0.3.3.zip.sha256']
        (self.root / 'dist' / self.assets[0]).write_bytes(b'production fixture')
        self.checksum()

    def checksum(self):
        name = self.assets[0]
        digest = hashlib.sha256((self.root / 'dist' / name).read_bytes()).hexdigest()
        (self.root / 'dist' / self.assets[1]).write_text(f'{digest}  {name}\n')

    def remote(self, state, count=2):
        (self.root / 'state').write_text(state)
        for name in self.assets[:count]:
            (self.root / 'remote' / name).write_bytes((self.root / 'dist' / name).read_bytes())

    def run_publisher(self, success=True):
        script = Path(__file__).resolve().with_name('publish-release.sh')
        env = dict(os.environ, PUBLISH_FIXTURE=str(self.root), PATH=str(self.root) + os.pathsep + os.environ['PATH'])
        result = subprocess.run(['bash', str(script), self.version, 'example/aauth', str(self.root / 'dist')], env=env, capture_output=True, text=True)
        self.assertEqual(result.returncode == 0, success, result.stderr + result.stdout)

    def assert_no_mutations(self):
        import json
        for line in (self.root / 'calls').read_text().splitlines():
            self.assertNotIn(json.loads(line)[1], ['create', 'upload', 'edit'])

    def test_new_release_publishes_zip_before_checksum(self):
        self.run_publisher()
        import json
        uploads = [json.loads(line)[3] for line in (self.root / 'calls').read_text().splitlines() if json.loads(line)[1] == 'upload']
        self.assertEqual([Path(p).name for p in uploads], self.assets)
        self.assertEqual((self.root / 'state').read_text(), 'published')

    def test_identical_public_release_is_unchanged(self):
        self.remote('published')
        self.run_publisher()
        self.assert_no_mutations()

    def test_different_public_release_is_rejected(self):
        self.remote('published')
        (self.root / 'remote' / self.assets[0]).write_bytes(b'different')
        self.run_publisher(False)
        self.assert_no_mutations()

    def test_incomplete_public_release_is_rejected(self):
        self.remote('published', 0)
        self.run_publisher(False)
        self.assert_no_mutations()

    def test_interrupted_draft_resumes(self):
        self.remote('draft', 1)
        self.run_publisher()
        self.assertTrue((self.root / 'remote' / self.assets[1]).exists())

    def test_draft_mismatch_is_checked_before_upload(self):
        self.remote('draft', 1)
        (self.root / 'remote' / self.assets[0]).write_bytes(b'different')
        self.run_publisher(False)
        self.assert_no_mutations()

    def test_api_failure_is_not_treated_as_a_missing_release(self):
        self.remote('api-error', 0)
        self.run_publisher(False)
        self.assert_no_mutations()

    def test_local_checksum_mismatch_is_rejected(self):
        (self.root / 'dist' / self.assets[0]).write_bytes(b'tampered')
        self.run_publisher(False)
        self.assert_no_mutations()


if __name__ == '__main__':
    unittest.main()
