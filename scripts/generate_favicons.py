import os
import json
import base64
from PIL import Image

def prepare_square(path, padding_pct=0.03):
    img = Image.open(path).convert('RGBA')
    bbox = img.getbbox()
    cropped = img.crop(bbox)
    w, h = cropped.size
    max_dim = max(w, h)
    pad = int(max_dim * padding_pct)
    new_dim = max_dim + 2 * pad
    square = Image.new('RGBA', (new_dim, new_dim), (0, 0, 0, 0))
    offset_x = (new_dim - w) // 2
    offset_y = (new_dim - h) // 2
    square.paste(cropped, (offset_x, offset_y), cropped)
    return square

# 1. PROCESS SOFTWARE TECHNOLOGIES LOGO FOR ST-WEB
st_logo_path = r'C:\Software Technologies\Logotipos e Imagenes\Empresa -  SOFTWARE TECHNOLOGIES LOGO\Software-Technologies_Isotipo-SinFondo.png'
st_sq = prepare_square(st_logo_path)

st_web_pub = r'C:\Software Technologies\Desarrollo de Software Corporativo\SoftwareTech-Web\public'
st_web_favicons = os.path.join(st_web_pub, 'favicons')
os.makedirs(st_web_favicons, exist_ok=True)

# Generate multi-size ICO in root public and favicons
ico_sizes = [(16, 16), (24, 24), (32, 32), (48, 48), (64, 64), (128, 128), (256, 256)]
st_sq.save(os.path.join(st_web_pub, 'favicon.ico'), format='ICO', sizes=ico_sizes)
st_sq.save(os.path.join(st_web_favicons, 'favicon.ico'), format='ICO', sizes=ico_sizes)

# PNGs for AdminLTE full favicon
adminlte_sizes = {
    'apple-icon-57x57.png': 57,
    'apple-icon-60x60.png': 60,
    'apple-icon-72x72.png': 72,
    'apple-icon-76x76.png': 76,
    'apple-icon-114x114.png': 114,
    'apple-icon-120x120.png': 120,
    'apple-icon-144x144.png': 144,
    'apple-icon-152x152.png': 152,
    'apple-icon-180x180.png': 180,
    'android-icon-36x36.png': 36,
    'android-icon-48x48.png': 48,
    'android-icon-72x72.png': 72,
    'android-icon-96x96.png': 96,
    'android-icon-144x144.png': 144,
    'android-icon-192x192.png': 192,
    'favicon-16x16.png': 16,
    'favicon-32x32.png': 32,
    'favicon-96x96.png': 96,
    'ms-icon-70x70.png': 70,
    'ms-icon-144x144.png': 144,
    'ms-icon-150x150.png': 150,
    'ms-icon-310x310.png': 310,
}

for fname, s in adminlte_sizes.items():
    resized = st_sq.resize((s, s), Image.Resampling.LANCZOS)
    resized.save(os.path.join(st_web_favicons, fname), format='PNG')

# Public root shortcuts
st_sq.resize((32, 32), Image.Resampling.LANCZOS).save(os.path.join(st_web_pub, 'favicon.png'), format='PNG')
st_sq.resize((180, 180), Image.Resampling.LANCZOS).save(os.path.join(st_web_pub, 'apple-touch-icon.png'), format='PNG')

# Manifest for ST-Web
manifest_data = {
    'name': 'Software Technologies',
    'short_name': 'SoftwareTech',
    'icons': [
        {'src': '/favicons/android-icon-36x36.png', 'sizes': '36x36', 'type': 'image/png', 'density': '0.75'},
        {'src': '/favicons/android-icon-48x48.png', 'sizes': '48x48', 'type': 'image/png', 'density': '1.0'},
        {'src': '/favicons/android-icon-72x72.png', 'sizes': '72x72', 'type': 'image/png', 'density': '1.5'},
        {'src': '/favicons/android-icon-96x96.png', 'sizes': '96x96', 'type': 'image/png', 'density': '2.0'},
        {'src': '/favicons/android-icon-144x144.png', 'sizes': '144x144', 'type': 'image/png', 'density': '3.0'},
        {'src': '/favicons/android-icon-192x192.png', 'sizes': '192x192', 'type': 'image/png', 'density': '4.0'},
    ],
    'theme_color': '#030712',
    'background_color': '#030712',
    'display': 'standalone'
}
with open(os.path.join(st_web_favicons, 'manifest.json'), 'w', encoding='utf-8') as f:
    json.dump(manifest_data, f, indent=2)

# High-res SVG for ST-Web
high_res_png_path = os.path.join(st_web_favicons, 'apple-icon-180x180.png')
with open(high_res_png_path, 'rb') as f:
    b64_img = base64.b64encode(f.read()).decode('ascii')

svg_content = f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 180 180" width="180" height="180">
  <image href="data:image/png;base64,{b64_img}" width="180" height="180" />
</svg>'''

with open(os.path.join(st_web_pub, 'favicon.svg'), 'w', encoding='utf-8') as f:
    f.write(svg_content)
with open(os.path.join(st_web_pub, 'images', 'favicon.svg'), 'w', encoding='utf-8') as f:
    f.write(svg_content)

print('ST-Web favicons generated successfully.')

# 2. PROCESS NEXUS BLUEPRINT STUDIO FAVICONS
nex_logo_path = r'C:\Software Technologies\Logotipos e Imagenes\Nexus - SOFTWARE  TECHNOLOGIES IA\Nexus_Imagotipo_SinFondo_SoftwareTechnologies.png'
nex_sq = prepare_square(nex_logo_path)

nex_app_dir = r'C:\Software Technologies\Desarrollo de Software Corporativo\Nexus-Blueprint-Studio\frontend\src\app'
nex_pub_dir = r'C:\Software Technologies\Desarrollo de Software Corporativo\Nexus-Blueprint-Studio\frontend\public'

# Generate ICO for Nexus
nex_sq.save(os.path.join(nex_app_dir, 'favicon.ico'), format='ICO', sizes=ico_sizes)
nex_sq.save(os.path.join(nex_pub_dir, 'favicon.ico'), format='ICO', sizes=ico_sizes)

# Generate icon.png and apple-icon.png for Next.js app directory
nex_sq.resize((32, 32), Image.Resampling.LANCZOS).save(os.path.join(nex_app_dir, 'icon.png'), format='PNG')
nex_sq.resize((180, 180), Image.Resampling.LANCZOS).save(os.path.join(nex_app_dir, 'apple-icon.png'), format='PNG')

# Generate icons in public directory
nex_sq.resize((32, 32), Image.Resampling.LANCZOS).save(os.path.join(nex_pub_dir, 'icon.png'), format='PNG')
nex_sq.resize((180, 180), Image.Resampling.LANCZOS).save(os.path.join(nex_pub_dir, 'apple-icon.png'), format='PNG')
nex_sq.resize((192, 192), Image.Resampling.LANCZOS).save(os.path.join(nex_pub_dir, 'icon-192.png'), format='PNG')
nex_sq.resize((512, 512), Image.Resampling.LANCZOS).save(os.path.join(nex_pub_dir, 'icon-512.png'), format='PNG')

print('Nexus favicons generated successfully.')
