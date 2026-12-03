"""Fail a release when gettext source, POT, Greek PO or compiled MO drift."""
from pathlib import Path
import re
import polib

root = Path(__file__).resolve().parents[1]
pot = polib.pofile(str(root / 'languages/foody-woocommerce-integration.pot'))
po = polib.pofile(str(root / 'languages/foody-woocommerce-integration-el.po'))
mo = polib.mofile(str(root / 'languages/foody-woocommerce-integration-el.mo'))
template = {e.msgid: e for e in pot}
greek = {e.msgid: e for e in po if not e.obsolete}
compiled = {e.msgid: e for e in mo}
assert template.keys() == greek.keys(), 'Update the Greek PO after regenerating the POT'
literal = r"'((?:\\.|[^'\\])*)'"
calls = re.compile(r'(?<![\w])(?:__|esc_html__|esc_attr__|_n)\(\s*' + literal)
source = set()
for path in [root / 'foody-woocommerce-integration.php', *sorted((root / 'includes').glob('*.php'))]:
    text = path.read_text(encoding='utf-8')
    for match in calls.finditer(text):
        value = match[1].replace("\\'", "'").replace('\\\\', '\\')
        source.add(value)
        assert value in template, f'Regenerate POT: {path.name}: {value}'
header_entries = { 'Foody WooCommerce Integration', 'https://github.com/GeorgeWebDevCy/foody-woocommerce-integration',
                   'Configurable catalog synchronization and promotions for Delivery Hero Partner API merchants.',
                   'George Nicolaou', 'https://profiles.wordpress.org/orionas.elite/' }
assert set(template) == source | header_entries, 'Remove obsolete POT entries after changing source strings'
placeholders = lambda s: sorted(re.findall(r'%(?:\d+\$)?[sdf]', s))
for message, entry in template.items():
    translated = greek[message]
    assert not translated.fuzzy, f'Unreviewed Greek translation: {message}'
    values = list(translated.msgstr_plural.values()) if entry.msgid_plural else [translated.msgstr]
    assert values and all(values), f'Missing Greek translation: {message}'
    assert all(placeholders(v) == placeholders(message) for v in values), f'Placeholder mismatch: {message}'
    assert message in compiled, f'Recompile Greek MO: {message}'
    assert compiled[message].msgstr == translated.msgstr and compiled[message].msgstr_plural == translated.msgstr_plural, f'Stale Greek MO: {message}'
print(f'Translations verified: {len(template)} entries; Greek complete; English source; MO current.')
