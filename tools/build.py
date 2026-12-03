"""Allowlisted runtime package. Never package the whole working directory."""
from pathlib import Path
import hashlib, json, re, zipfile

root = Path(__file__).resolve().parents[1]
version = re.search(r' \* Version: ([0-9.]+)', (root / 'foody-woocommerce-integration.php').read_text()).group(1)
target = root / 'dist' / ('foody-woocommerce-integration-' + version + '.zip')
target.parent.mkdir(exist_ok=True)
allowed = [root / name for name in ['foody-woocommerce-integration.php', 'readme.txt', 'LICENSE.txt']]
for folder in ['includes', 'lib', 'assets']:
    allowed.extend(f for f in (root / folder).rglob('*') if f.is_file() and '.git' not in f.parts)
assert all(f.exists() for f in allowed)
with zipfile.ZipFile(target, 'w', compression=zipfile.ZIP_DEFLATED) as archive:
    for file in sorted(allowed):
        rel = file.relative_to(root).as_posix()
        assert not any(part in rel for part in ['private-docs', '.local-backups', '.env', 'tests/'])
        archive.write(file, 'foody-woocommerce-integration/' + rel)
with zipfile.ZipFile(target) as archive:
    assert len(archive.namelist()) == len(allowed)
manifest = {'version': version, 'files': len(allowed), 'sha256': hashlib.sha256(target.read_bytes()).hexdigest(), 'zip': str(target)}
(root / 'dist' / ('manifest-' + version + '.json')).write_text(json.dumps(manifest, indent=2))
print(json.dumps(manifest))
