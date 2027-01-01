#!/usr/bin/env python3
"""Read immutable GitHub snapshots and prepare metadata with pinned Pulse. No writes to GitHub."""
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import urllib.request

PULSE_COMMIT = '1afe42cbd3df2e6c171e388cba77ec74f40f9f6e'
REPOSITORY = 'ddhq-projects/aauth'


def command(*args):
    return subprocess.check_output(args, text=True)


def stable_version(tag):
    if re.fullmatch(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)', tag):
        return tuple(map(int, tag.split('.')))
    return None


def prepare(version, repo, dist):
    if repo != REPOSITORY or not re.fullmatch(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?', version):
        raise ValueError('Unexpected repository or release version.')
    did = os.environ.get('FAIR_DID', '')
    if not re.fullmatch(r'did:plc:[a-z2-7]{24}', did):
        raise ValueError('A valid FAIR_DID is required.')
    pulse = os.environ.get('FAIR_PULSE_PATH', '')
    if not pulse or command('git', '-C', pulse, 'rev-parse', 'HEAD').strip() != PULSE_COMMIT:
        raise ValueError('FAIR_PULSE_PATH must point to the pinned Pulse checkout.')
    dist = Path(dist).resolve()
    script = Path(__file__).resolve().parent
    archive = dist / f'aauth-{version}.zip'
    subprocess.run(['bash', str(script / 'verify-release.sh'), str(archive), version], check=True)
    pages = json.loads(command('gh', 'api', '--paginate', '--slurp', f'repos/{repo}/releases?per_page=100'))
    releases = [release for page in pages for release in page]
    matching = [r for r in releases if r['tag_name'] == version]
    if len(matching) > 1:
        raise ValueError('Multiple releases for the requested version.')
    current = matching[0] if matching else None
    has_metadata = lambda r: any(a['name'] == 'fair-metadata.json' for a in r['assets'])
    replay_available = current is not None and has_metadata(current)
    target = tuple(map(int, version.split('-', 1)[0].split('.')))
    stable = [r for r in releases if not r['draft'] and not r['prerelease'] and stable_version(r['tag_name'])]
    if current and not current['draft'] and not replay_available:
        raise ValueError(f'Release {version} is already public without FAIR metadata. '
                         'Push a new version tag; Actions must create and publish its own draft.')
    if not replay_available and any(stable_version(r['tag_name']) >= target for r in stable):
        raise ValueError('A new release must follow the published stable versions.')
    predecessors = [r for r in stable if stable_version(r['tag_name']) < target and has_metadata(r)]
    previous = max(predecessors, key=lambda r: stable_version(r['tag_name'])) if predecessors else None
    # Once a FAIR channel exists, do not silently skip a newer incomplete stable release.
    if previous and any(stable_version(previous['tag_name']) < stable_version(r['tag_name']) < target and not has_metadata(r) for r in stable):
        raise ValueError('A newer published stable release is missing FAIR metadata.')
    with tempfile.TemporaryDirectory(prefix='aauth-fair-inputs-') as tmp:
        tmp = Path(tmp)

        def download(release, name):
            if not release:
                return '-'
            folder = tmp / name
            folder.mkdir()
            subprocess.run(['gh', 'release', 'download', release['tag_name'], '--repo', repo,
                            '--pattern', 'fair-metadata.json', '--dir', str(folder)], check=True)
            return str(folder / 'fair-metadata.json')

        previous_file = download(previous, 'previous')
        replay_file = download(current, 'replay') if replay_available else '-'
        with urllib.request.urlopen(f'https://plc.directory/{did}', timeout=30) as response:
            did_document = response.read()
        did_file = tmp / 'did-document.json'
        did_file.write_bytes(did_document)
        env = dict(os.environ, SOURCE_DATE_EPOCH=command('git', 'log', '-1', '--format=%ct').strip())
        subprocess.run(['php', str(script / 'generate-fair-release.php'), version, str(archive),
                        str(dist / 'fair-metadata.json'), previous_file, replay_file, str(did_file)], env=env, check=True)
    subprocess.run(['php', str(script / 'verify-fair-release.php'), str(dist / 'fair-metadata.json'), did, version, str(archive)], check=True)


if __name__ == '__main__':
    try:
        if len(sys.argv) != 4:
            raise ValueError('Usage: prepare-fair-release.py <version> <owner/repository> <dist>')
        prepare(*sys.argv[1:])
    except (ValueError, OSError, subprocess.CalledProcessError) as error:
        # Do not include process environment or private signing material.
        print(f'FAIR preparation failed: {error}', file=sys.stderr)
        sys.exit(1)
