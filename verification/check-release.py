"""Run from the repository root. Check the current plugin archive against the working source."""
import hashlib
import re
import stat
from pathlib import Path
from zipfile import ZipFile


def require(value, message):
    if not value:
        raise SystemExit(message)


root = Path('vibeport')
main = (root / 'vibeport.php').read_text()
version = re.search(r"const VERSION = '([0-9]+\.[0-9]+\.[0-9]+)';", main).group(1)
require(f'* Version: {version}\n' in main, 'Plugin header version mismatch')
require(f'Stable tag: {version}\n' in (root / 'readme.txt').read_text(), 'Stable tag mismatch')
archive = Path('dist') / f'VibePort-{version}.zip'
digest = hashlib.sha256(archive.read_bytes()).hexdigest()
require(f'{digest}  {archive.name}' in Path('dist/SHA256SUMS').read_text().splitlines(), 'Checksum mismatch')
require(f'(dist/{archive.name})' in Path('README.md').read_text(), 'Download link mismatch')
readme = (root / 'readme.txt').read_text()
for key in ('Requires at least', 'Requires PHP'):
    header = re.search(rf'^ \* {key}: ([0-9.]+)$', main, re.MULTILINE)
    require(header and f'{key}: {header.group(1)}\n' in readme, f'{key} mismatch')
require(' * License: GPL-2.0-or-later' in main and 'License: GPLv2 or later' in readme,
        'Review the license declarations')
require('GNU GENERAL PUBLIC LICENSE' in (root / 'LICENSE.txt').read_text(), 'Missing bundled license')
for heading in ('Installation', 'External services', 'Changelog'):
    require(f'== {heading} ==' in readme, f'Missing {heading} section')
require(f'= {version} ' in readme.split('== Changelog ==')[-1], 'Missing version changelog')
for name in ('START-HERE', 'FEATURES', 'SENTINEL', 'TOOLS'):
    guide = (root / 'guide' / f'{name}.md').read_text()
    require(version in guide, f'Guide version missing in {name}')
require(archive.name in (root / 'guide' / 'START-HERE.md').read_text(), 'Installation guide ZIP mismatch')
sources = {str(p.as_posix()): p for p in root.rglob('*') if p.is_file()}
with ZipFile(archive) as z:
    names = z.namelist()
    require(len(names) == len({n.casefold() for n in names}), 'Duplicate or case-colliding archive entry')
    for f in z.infolist():
        parts = f.filename.rstrip('/').split('/')
        require(parts[0] == 'vibeport' and not any(p.startswith('.') or not p for p in parts)
                and not stat.S_ISLNK(f.external_attr >> 16) and '\\' not in f.filename,
                'Invalid archive entry')
        if f.is_dir():
            continue
        require(f.filename in sources and not sources[f.filename].is_symlink(), 'Unexpected archive file')
        require(not set(parts) & {'node_modules', 'wp-config.php', 'runtime', 'tests'}
                and not f.filename.endswith(('.log', '.sql', '.pem', '.key', '.sqlite')), 'Development file in ZIP')
        require(z.read(f) == sources.pop(f.filename).read_bytes(), f'Content mismatch in {f.filename}')
    require(not sources, 'Source files missing from archive')
print(f'PASS VibePort {version} metadata, checksum, archive layout and source parity')
