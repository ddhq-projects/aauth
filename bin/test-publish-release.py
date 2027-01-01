#!/usr/bin/env python3
"""Exercise the real publisher against a local gh double; no GitHub writes."""
import hashlib
import json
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
    if (root / 'corrupt_download').exists() and target.name == 'final':
        (target / name).write_bytes(b'corrupted download')
elif args[1] == 'create':
    assert state == 'absent'
    (root / 'state').write_text('draft')
elif args[1] == 'upload':
    assert state in ('draft', 'published')
    assert '--clobber' not in args
    source = pathlib.Path(args[3])
    if (root / 'fail_upload').exists() and source.name == 'fair-metadata.json': sys.exit(1)
    target = root / 'remote' / source.name
    assert not target.exists()
    shutil.copyfile(source, target)
elif args[1] == 'edit':
    assert state in ('draft', 'published')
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
        self.assets = ['aauth-0.3.3.zip', 'aauth-0.3.3.zip.sha256', 'fair-metadata.json']
        (self.root / 'dist' / self.assets[0]).write_bytes(b'production fixture')
        self.checksum()

    def checksum(self):
        name = self.assets[0]
        digest = hashlib.sha256((self.root / 'dist' / name).read_bytes()).hexdigest()
        (self.root / 'dist' / self.assets[1]).write_text(f'{digest}  {name}\n')
        metadata = {'id': 'did:plc:abcdefghijklmnopqrstuvwx', 'type': 'wp-plugin', 'slug': 'aauth',
                    'filename': 'aauth/aauth.php', 'releases': [{'version': self.version,
                    'artifacts': {'package': [{'url': f'https://github.com/ddhq-projects/aauth/releases/download/{self.version}/{name}',
                    'checksum': f'sha256:{digest}', 'signature': 'fixture-signature'}]}}]}
        (self.root / 'dist' / 'fair-metadata.json').write_text(json.dumps(metadata))

    def remote(self, state, count=3):
        (self.root / 'state').write_text(state)
        for name in self.assets[:count]:
            (self.root / 'remote' / name).write_bytes((self.root / 'dist' / name).read_bytes())

    def run_publisher(self, success=True):
        script = Path(__file__).resolve().with_name('publish-release.sh')
        env = dict(os.environ, PUBLISH_FIXTURE=str(self.root), FAIR_DID='did:plc:abcdefghijklmnopqrstuvwx', PATH=str(self.root) + os.pathsep + os.environ['PATH'])
        result = subprocess.run(['bash', str(script), self.version, 'ddhq-projects/aauth', str(self.root / 'dist')], env=env, capture_output=True, text=True)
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

    def test_manually_published_empty_release_is_completed(self):
        self.remote('published', 0)
        self.run_publisher()
        import json
        uploads = [json.loads(line)[3] for line in (self.root / 'calls').read_text().splitlines() if json.loads(line)[1] == 'upload']
        self.assertEqual([Path(p).name for p in uploads], self.assets)
        self.assertEqual((self.root / 'state').read_text(), 'published')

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

    def test_public_release_missing_metadata_is_completed(self):
        self.remote('published', 2)
        before = (self.root / 'remote' / self.assets[0]).read_bytes()
        self.run_publisher()
        import json
        uploads = [json.loads(line)[3] for line in (self.root / 'calls').read_text().splitlines() if json.loads(line)[1] == 'upload']
        self.assertEqual([Path(p).name for p in uploads], [self.assets[2]])
        self.assertEqual((self.root / 'remote' / self.assets[0]).read_bytes(), before)
        self.assertEqual((self.root / 'state').read_text(), 'published')

    def test_changed_metadata_is_rejected_before_upload(self):
        self.remote('draft', 3)
        (self.root / 'remote' / self.assets[2]).write_text('{}')
        self.run_publisher(False)
        self.assert_no_mutations()

    def test_missing_local_metadata_is_rejected(self):
        (self.root / 'dist' / self.assets[2]).unlink()
        self.run_publisher(False)
        self.assert_no_mutations()

    def test_failed_metadata_upload_leaves_draft_and_can_resume(self):
        (self.root / 'fail_upload').touch()
        self.run_publisher(False)
        self.assertEqual((self.root / 'state').read_text(), 'draft')
        (self.root / 'fail_upload').unlink()
        self.run_publisher()
        self.assertEqual((self.root / 'state').read_text(), 'published')

    def test_downloaded_bytes_must_match_before_publication(self):
        (self.root / 'corrupt_download').touch()
        self.run_publisher(False)
        self.assertEqual((self.root / 'state').read_text(), 'draft')

    def test_prerelease_does_not_replace_latest(self):
        old = self.assets[:2]
        self.version = '0.3.4-beta.1'
        self.assets = [f'aauth-{self.version}.zip', f'aauth-{self.version}.zip.sha256', 'fair-metadata.json']
        for before, after in zip(old, self.assets[:2]):
            (self.root / 'dist' / before).rename(self.root / 'dist' / after)
        self.checksum()
        self.run_publisher()
        calls = [json.loads(line) for line in (self.root / 'calls').read_text().splitlines()]
        edit = next(c for c in calls if c[1] == 'edit')
        self.assertIn('--prerelease', edit)
        self.assertIn('--latest=false', edit)


if __name__ == '__main__':
    unittest.main()
