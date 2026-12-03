"""Require an explicit documentation review when first-party implementation changes."""
from pathlib import Path
import argparse, hashlib, json, re

root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--refresh', action='store_true', help='Record reviewed source after updating docs/features.md')
args = parser.parse_args()
doc = root / 'docs/features.md'
manifest = root / 'docs/features-sources.json'
version = re.search(r' \* Version: ([0-9.]+)', (root / 'foody-woocommerce-integration.php').read_text()).group(1)
assert f'**Documented version: {version}.' in doc.read_text(encoding='utf-8'), 'Update the documented version'
paths = [root / n for n in ('foody-woocommerce-integration.php', 'wpml-config.xml', 'readme.txt', 'README.md',
                           'tools/build.py', 'tools/check-translations.py', 'tools/check-feature-docs.py')]
paths += sorted((root / 'includes').glob('*.php'))
paths += [root / 'assets/admin.js', root / 'assets/admin.css']
digest = lambda p: hashlib.sha256(p.read_bytes().replace(bytes([13, 10]), bytes([10]))).hexdigest()
snapshot = {'version': version, 'feature_reference_sha256': digest(doc),
            'sources': {p.relative_to(root).as_posix(): digest(p) for p in paths}}
if args.refresh:
    manifest.write_text(json.dumps(snapshot, indent=2) + '\n', encoding='utf-8')
else:
    assert manifest.exists(), 'Review the feature reference and run this check with --refresh'
    assert json.loads(manifest.read_text()) == snapshot, 'Implementation or reference changed: review docs/features.md, then run tools/check-feature-docs.py --refresh'
settings = (root / 'includes/class-settings.php').read_text(encoding='utf-8')
defaults = settings.split('public static function defaults()', 1)[1].split('public static function get()', 1)[0]
keys = set(re.findall(r"'([a-z_]+)'\s*=>", defaults))
operations = set(re.findall(r"case '([a-z_]+)':", (root / 'includes/class-admin.php').read_text(encoding='utf-8')))
text = doc.read_text(encoding='utf-8')
assert all(f'`{key}`' in text for key in keys | operations), 'Document every setting and admin action'
print(f'Feature reference verified: v{version}, {len(keys)} settings, {len(operations)} actions, {len(paths)} reviewed sources.')
