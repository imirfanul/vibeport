"""Build one deterministic VibePort ZIP from the repository root and run preflight."""
from hashlib import sha256
from io import BytesIO
from pathlib import Path
import re
import subprocess
import sys
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED

root = Path('vibeport')
version = re.search(r"const VERSION = '([0-9]+\.[0-9]+\.[0-9]+)';", (root / 'vibeport.php').read_text()).group(1)
target = Path('dist') / f'VibePort-{version}.zip'
sums = target.parent / 'SHA256SUMS'
buffer = BytesIO()
with ZipFile(buffer, 'w') as archive:
    for path in sorted(root.rglob('*')):
        if path.is_symlink() or any(part.startswith('.') for part in path.parts):
            raise SystemExit(f'Unexpected hidden file or symlink {path}')
        if path.is_dir():
            continue
        if path.suffix.lower() not in {'.php', '.md', '.txt', '.css', '.js', '.svg', '.html', '.json'}:
            raise SystemExit(f'Review unexpected file {path}')
        entry = ZipInfo(path.as_posix(), date_time=(1980, 1, 1, 0, 0, 0))
        entry.create_system = 3
        entry.external_attr = 0o100644 << 16
        archive.writestr(entry, path.read_bytes(), compress_type=ZIP_DEFLATED, compresslevel=9)
data = buffer.getvalue()
digest = sha256(data).hexdigest()
old_sums = sums.read_bytes()
old_zip = target.read_bytes() if target.exists() else None
records = [s for s in old_sums.decode().splitlines() if not s.endswith('  ' + target.name)]
records.append(f'{digest}  {target.name}')
try:
    target.write_bytes(data)
    sums.write_text('\n'.join(records) + '\n')
    subprocess.run([sys.executable, 'verification/check-release.py'], check=True)
except BaseException:
    sums.write_bytes(old_sums)
    if old_zip is None:
        target.unlink(missing_ok=True)
    else:
        target.write_bytes(old_zip)
    raise
print(records[-1])
