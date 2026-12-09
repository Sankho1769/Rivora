# Rivora — Frontend asset pack

For the college forum project using HTML, CSS, JavaScript, PHP and MySQL.

## Assets
- `brand/logo.png`: transparent generated Rivora wordmark (no infinity symbol).
- `brand/logo.svg`: traced, scalable version of the same wordmark.
- `brand/logo-dark.*`: cream wordmark for dark backgrounds.
- `brand/logo-mark.*`: R monogram for compact use; `app-icon.*` and `favicon.ico` use the same R.
- `brand/logo-light-card.*`, `logo-dark-card.*`, `logo-stacked.*`: optional brand lockups.
- `hero/hero-banner.webp`: text-free olive hero artwork; full PNG and smaller WebP included.
- `icons/`, `backgrounds/`, `illustrations/`, `avatars/`, `decorations/`: supporting visual assets.
- `references/`: updated homepage mockup and button/filter design guides; not functional UI.

## Usage
```html
<link rel="icon" href="assets/brand/favicon.ico">
<img src="assets/brand/logo.svg" alt="Rivora">
```
```css
.hero { background: #f4dfbd url('../assets/hero/hero-banner.webp') center / cover no-repeat; }
```
Adjust paths to match your project folder structure. Palette: cream #FFF7EA, beige #F4DFBD, olive #465409, text #302417.

## Notes
Old infinity-symbol files and the legacy asset sheet have been removed. The new SVG wordmark is a traced monochrome approximation of the generated PNG. The R monogram is derived from the capital R. Some supporting illustrations, avatars and textures are small crops from the original asset sheet. The homepage reference is a static mockup, not a working site. PHP/MySQL functionality and phpMyAdmin verification are not part of this asset archive.
