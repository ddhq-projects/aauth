#!/usr/bin/env python3
"""Exercise preparation decisions without network or signing secrets."""
import importlib.util
import io
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.dont_write_bytecode = True
spec = importlib.util.spec_from_file_location('prepare_fair', Path(__file__).with_name('prepare-fair-release.py'))
prepare_fair = importlib.util.module_from_spec(spec)
spec.loader.exec_module(prepare_fair)


def release(version, metadata=False, draft=False, prerelease=False, assets=()):
    names = ([{'name': 'fair-metadata.json'}] if metadata else []) + [{'name': name} for name in assets]
    return {'tag_name': version, 'draft': draft, 'prerelease': prerelease, 'assets': names}


class HistoryTest(unittest.TestCase):
    def prepare(self, releases, version='0.3.4', api_error=False):
        commands = []

        def command(*args):
            if args[0] == 'git':
                return prepare_fair.PULSE_COMMIT if args[-1] == 'HEAD' else '1798788350'
            if api_error:
                raise subprocess.CalledProcessError(1, args)
            return json.dumps([releases])

        def run(args, **kwargs):
            commands.append(args)
            if args[:3] == ['gh', 'release', 'download']:
                folder = Path(args[args.index('--dir') + 1])
                (folder / 'fair-metadata.json').write_text(json.dumps({'snapshot': args[3]}))
            if len(args) > 1 and str(args[1]).endswith('generate-fair-release.php'):
                self.previous = json.loads(Path(args[5]).read_text()) if args[5] != '-' else None
                self.replay = json.loads(Path(args[6]).read_text()) if args[6] != '-' else None

        self.previous = self.replay = None
        env = {'FAIR_DID': 'did:plc:abcdefghijklmnopqrstuvwx', 'FAIR_PULSE_PATH': '/fixture/pulse'}
        with tempfile.TemporaryDirectory() as dist, patch.dict(os.environ, env), \
             patch.object(prepare_fair, 'command', side_effect=command), \
             patch.object(prepare_fair.subprocess, 'run', side_effect=run), \
             patch.object(prepare_fair.urllib.request, 'urlopen', return_value=io.BytesIO(b'{}')):
            prepare_fair.prepare(version, prepare_fair.REPOSITORY, dist)
        self.assertTrue(all(args[1:3] != ['release', 'upload'] for args in commands))

    def test_first_fair_release_follows_legacy_zip_only_versions(self):
        self.prepare([release('0.3.2')])
        self.assertIsNone(self.previous)
        self.assertIsNone(self.replay)

    def test_newest_previous_stable_snapshot_is_selected(self):
        self.prepare([release('0.3.2'), release('0.3.3', True)])
        self.assertEqual(self.previous, {'snapshot': '0.3.3'})

    def test_replay_uses_the_canonical_version_snapshot(self):
        self.prepare([release('0.3.3', True), release('0.3.4', True), release('0.3.5', True)])
        self.assertEqual(self.replay, {'snapshot': '0.3.4'})
        self.assertEqual(self.previous, {'snapshot': '0.3.3'})

    def test_partial_draft_can_prepare_metadata(self):
        self.prepare([release('0.3.3', True), release('0.3.4', draft=True)])
        self.assertIsNone(self.replay)

    def test_prerelease_preserves_stable_history(self):
        self.prepare([release('0.3.3', True)], '0.3.4-beta.1')
        self.assertEqual(self.previous, {'snapshot': '0.3.3'})

    def test_manually_published_current_release_is_completed_from_history(self):
        self.prepare([release('0.3.3', True), release('0.3.4')], '0.3.4')
        self.assertEqual(self.previous, {'snapshot': '0.3.3'})
        self.assertIsNone(self.replay)

    def test_manual_release_follows_an_empty_public_version(self):
        self.prepare([release('0.3.4', True), release('0.3.5'), release('0.3.6')], '0.3.6')
        self.assertEqual(self.previous, {'snapshot': '0.3.4'})
        self.assertIsNone(self.replay)

    def test_first_complete_fair_release_can_follow_an_empty_public_version(self):
        self.prepare([release('0.3.2'), release('0.3.3')], '0.3.4')
        self.assertIsNone(self.previous)
        self.assertIsNone(self.replay)

    def test_new_release_cannot_regress_the_stable_version(self):
        with self.assertRaises(ValueError):
            self.prepare([release('0.3.5', True)])

    def test_missing_snapshot_in_an_existing_fair_channel_is_rejected(self):
        with self.assertRaises(ValueError):
            self.prepare([release('0.3.3', True), release('0.3.4', assets=('aauth-0.3.4.zip',))], '0.3.5')

    def test_api_failure_is_not_an_empty_release_history(self):
        with self.assertRaises(subprocess.CalledProcessError):
            self.prepare([], api_error=True)


if __name__ == '__main__':
    unittest.main()
