from pathlib import Path
import shutil

root = Path(__file__).resolve().parents[1]
assets = root / 'assets'
assets.mkdir(exist_ok=True)
generated = Path.home() / '.codex/generated_images/01a1875c-80e4-7861-a736-7745800c33b8'
shutil.copyfile(generated / 'exec-cc9fea74-8e08-4330-96d8-b6ad49ef0c6c.png', assets / 'banner.png')
shutil.copyfile(generated / 'exec-68da16c2-8cdd-4bda-885f-2c4f28ddca92.png', assets / 'icon.png')
for file in [root / 'foody-woocommerce-integration.php', *root.joinpath('includes').glob('*.php')]:
    text = file.read_text(encoding='utf-8').replace("'_fwi'", "'_gn_fwi'").replace('foody-integration/v1', 'gn-fwi/v1')
    file.write_text(text, encoding='utf-8')
print('Project artwork copied; source prefixes normalized.')
