"""Run from the repository root. Check the current plugin archive against the tracked source."""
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
sources = {str(p.as_posix()): p for p in root.rglob('*') if p.is_file()}
with ZipFile(archive) as z:
    names = z.namelist()
    require(len(names) == len(set(names)), 'Duplicate archive entry')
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
