# Changelog

All the changes to `preview` will be documented in this file.

## 2.5.0 - 2026-12-12

### Added

- Custom OpenType (`.otf`) font support alongside `.ttf` in `TextBlock`, with GD-backed font validation in `FontValidator`.
- `Font::sha256()` returning the expected SHA-256 checksum for each bundled font preset.
- `ColorConverter::toRgb()` to validate and convert hex codes or color names to RGB channels in one call.

### Changed

- `FontStorage` now pins its default jsDelivr CDN base URL to an immutable release tag (`@2.5.0`) and verifies every downloaded font against `Font::sha256()` before saving.
- `FontStorage::downloadAll()` now downloads all preset fonts concurrently via `curl_multi`, with internal download and locking logic split into `FontDownloader`, `FontTransfer`, and `FileLock`.
- Refactored text layout (`TextLayout`, replacing `Surveyor`) with a binary-search `LineWrapper`, 96 DPI vertical font metrics, and updated `LineHeight` multipliers (`Tight` and `Position` documented in `README.md`).
- Narrowed internal API surface: removed pass-through `TextLayout::wrapText()` and `TextLayout::calculateLineWidth()`, made `Writer::allocateColor()` private, removed internal `$layout` / `$writer` parameters from `Generator::__construct()`, moved encoding from `Format` into `Generator`, and moved internal text DTOs under `Yilanboy\Preview\Text\Data`.
- `Generator::output()` now encodes image bytes before sending the `Content-Type` header, and `Generator::save()` / `Generator::bytes()` preserve the underlying GD warning message inside `RenderFailure`.
- Extracted `ImageRenderer` from `Canvas\Image`, added proper center cropping for `ImageFit::Cover`, and sped up `ImageFit::Tile`.

### Fixed

- Prevented concurrent cold-cache font downloads from duplicating requests and prevented truncated or corrupt downloads from poisoning the font cache.
- Full CJK script, grapheme cluster, and non-ASCII word tokenization in `Tokenizer`.
- Filled intermediate buffers with tint color for transparent PNG opacity in `Canvas\Image`.
- Prevented output buffer leaks in `Generator::bytes()` on render failure and enforced the `PreviewException` contract across `Generator::save()`, `FontReader`, and `Tokenizer`.
- Rejected trailing newlines in hex color validation (`ColorConverter::isValidHex()`).
- Fixed playground example fallback, margin, temp file leak, and color hex mismatch.

## 2.4.0 - 2026-09-16

### Added

- `FontStorage` class to manage on-demand font downloading, local caching, and custom storage paths:
  - `FontStorage::setStoragePath(?string $path)` allows configuring the directory where downloaded fonts are cached (defaults to `sys_get_temp_dir() . '/yilanboy-preview/fonts'`).
  - `FontStorage::setBaseUrl(?string $url)` allows configuring a custom CDN mirror or internal base URL (defaults to jsDelivr CDN).
  - `FontStorage::download(Font $font)` and `FontStorage::downloadAll()` allow pre-warming fonts during Docker builds or deployment steps for offline and low-latency environments.
- Excluded the `fonts/` directory from Composer distribution archives (`/fonts export-ignore` in `.gitattributes`), reducing package installation size from ~38MB to under 50KB.

### Changed

- `Font::*->path()` now resolves font paths dynamically via `FontStorage::resolve()`. When rendering text with a preset font for the first time, the font is downloaded on demand and cached locally.

## 2.3.0 - 2026-07-15

### Added

- `Generator::quality()` configures output quality for lossy `JPEG` and `WEBP` images. It accepts values from `0` to
  `100`, and `null` keeps GD's default encoding behavior.
- Documentation now clarifies that `quality()` does not apply to `PNG` because PNG compression is lossless; changing PNG
  compression affects encoding speed and file size, not visual image quality.

### Fixed

- Snapshot image comparison now decodes fixtures by image type, so `WEBP` and `JPEG` output tests can be compared in
  addition to `PNG` snapshots.

## 2.2.0 - 2026-06-24

### Added

- New `Font` cases adding a Medium (500) weight for every bundled family, plus a new monospaced family: `InterMedium`,
  `RobotoMedium`, `JetBrainsMono`, `JetBrainsMonoMedium`, `NotoSansMedium`, `NotoSansSCMedium`, `NotoSansTCMedium`, and
  `NotoSansJPMedium`. Each family now ships a Regular (400) and a Medium (500) variant.

### Changed

- Bundled fonts are now static TrueType instances instead of variable fonts, so GD renders the intended weight and
  optical size (`imagettftext` cannot select an axis from a variable font). This changes the rendered output of the
  existing `Font::Inter` (now the 24pt optical cut), `Font::Roboto`, and `Font::NotoSans` cases — regenerate any cached
  images after upgrading.

## 2.1.0 - 2026-06-20

### Added

- `Generator::bytes()` renders the image and returns the encoded bytes as a string, which is convenient for framework
  responses (Laravel, Symfony) and object storage instead of writing to the output buffer or disk.

### Changed

- `Format::write()` now throws `RenderFailure` when GD fails to encode or write the image, surfacing failures that were
  previously silent. `Generator::bytes()` throws the same exception if the encoded data cannot be captured.

## 2.0.0 - 2026-06-15

First stable release of the 2.x line. It consolidates the `2.0.0-beta.1` through `2.0.0-beta.4` pre-releases listed
below; there are no functional changes since `2.0.0-beta.4`, only documentation and test additions. See the beta
entries for the full detail.

### Breaking

- Raise the minimum PHP requirement to `^8.4`, replace `Image\Builder` with the new `Generator` entry point, replace
  `Color\Converter` with a static top-level `ColorConverter`, remove the `backgroundColor` shortcut in favour of the
  dedicated background classes, and move background interfaces into the `Contracts` namespace.

### Added

- A `Canvas` layer (`Solid`, `Gradient`, and `Image` backgrounds), a `TextBlock`-based text system with `Font`,
  `FontSize`, `Alignment`, `LineHeight`, and `Position` enums, custom `.ttf` font support, multi-language rendering
  (Traditional/Simplified Chinese and Japanese), `Size`/`Margin`/`Format` presets, color validation, and snapshot-based
  image tests.

## 2.0.0-beta.4 - 2026-06-13

This is a pre-release intended for testing. Install it with `composer require yilanboy/preview:^2.0@beta`. APIs may
still change before the stable `2.0.0` release.

### Changed

- Flatten background namespaces: moved background components (`Background`, `Solid`, `Gradient`, `Image`, `ImageValidator`) directly into the `Yilanboy\Preview\Canvas` namespace, removing the nested `Background` namespace.
- Extract font reading logic: moved TrueType sfnt table parsing from `Surveyor` to a new `FontReader` class, injecting it into `Surveyor`'s constructor.
- Consolidate metric classes: removed `FontMetrics` and unified vertical metrics layout calculation directly using the `LineMetrics` class.

### Fixed

- Improve font parsing robustness: validate sfnt tables and handle binary unpacking errors gracefully using a new `unpackInts` helper that throws `RenderFailure` on corrupt font files.

## 2.0.0-beta.3 - 2026-06-12

This is a pre-release intended for testing. Install it with `composer require yilanboy/preview:^2.0@beta`. APIs may
still change before the stable `2.0.0` release.

### Added

- A new `LineMetrics` value object to encapsulate vertical font metrics (`unitsPerEm`, `ascender`, `descender`, `lineGap`).

### Fixed

- Accurate line height calculation: derive line heights directly from sfnt tables (`head` and `hhea`) instead of guessing via character bounding box probing.

## 2.0.0-beta.2 - 2026-06-11

This is a pre-release intended for testing. Install it with `composer require yilanboy/preview:^2.0@beta`. APIs may
still change before the stable `2.0.0` release.

### Added

- `Generator::dimensions(int $width, int $height)` to set a custom canvas size instead of a `Size` preset. Throws an
  `InvalidInput` exception when either value is below `1`.
- `TextBlock` now accepts a custom integer font size in pixels (`FontSize|int`) instead of only `FontSize` presets.
  Throws an `InvalidInput` exception when the value is below `1`.
- Package-level exceptions in the new `Exceptions` namespace: invalid input now throws `InvalidInput` and render-time
  GD failures throw `RenderFailure`, both implementing the `PreviewException` marker interface. Backward compatible:
  they extend the SPL `InvalidArgumentException` / `RuntimeException` the library threw before, so existing catch
  blocks keep working.

### Changed

- Text lines are measured once during wrapping: `Surveyor::wrapText()` now returns `MeasuredLine` objects (text plus
  pixel width) instead of plain strings, and placement reuses the stored widths rather than re-measuring each line
  with `imagettfbbox`.
- `Image` backgrounds decode the source file once and cache the bitmap, so rendering many canvases from the same
  background no longer re-reads and re-decodes the file on every draw.

## 2.0.0-beta.1 - 2026-06-09

This is a pre-release intended for testing. Install it with `composer require yilanboy/preview:^2.0@beta`. APIs may
still change before the stable `2.0.0` release.

### Breaking

- Raise the minimum PHP requirement from `^8.2` to `^8.4`.
- Remove `Image\Builder` and replace it with a new `Generator` class as the main entry point. This is an API rename and
  is not backward compatible.
- Replace `Color\Converter` with a top-level `ColorConverter`. Its methods are now static and dependency injection has
  been removed.
- Remove the `backgroundColor` shortcut. Backgrounds are now configured via dedicated background classes.
- Move background interfaces into a `Contracts` namespace (`Contracts\Background`).
- Rework text handling: a new `TextBlock` value object (text, color, font, font size, alignment, line height, position)
  and an internal `TextPlacer` layout engine replace the old inline text handling.

### Added

- Backgrounds in the new `Canvas\Background` namespace:
    - `Solid` for a single color.
    - `Gradient` with a `GradientDirection` enum (`Vertical`, `Horizontal`, `Diagonal`). Gradient rendering uses line
      drawing instead of pixel-by-pixel loops for better performance.
    - `Image` with an `ImageFit` enum (`Cover`, `Contain`, `Stretch`, `Tile`), configurable `opacity`, and a `tint`
      color shown through partial transparency.
    - `ImageValidator` to validate background image files.
- Text and fonts in the `Text` namespace:
    - `TextBlock` supporting a title and description that stack without overlapping when they share the same position.
    - Enums: `Position` (`Top`, `Center`, `Bottom`), `Alignment` (`Left`, `Center`, `Right`), `FontSize`, `LineHeight`,
      and `Font` for the bundled fonts.
    - Support for custom TrueType (`.ttf`) font paths, validated by `FontValidator` (non-TTF / OpenType files are
      rejected).
    - Multi-language text rendering for Traditional Chinese, Simplified Chinese, and Japanese, with appropriate word and
      character wrapping.
- Generator presets and output:
    - `Size` enum with dimension presets.
    - `Margin` enum with margin presets.
    - `Format` enum for image output format handling, integrated with `Generator`.
- Color validation:
    - `ColorConverter::isValidColor()` accepts a known color name (for example `white`, `black`) or a valid hex code.
    - Color validation is enforced at construction across all color-accepting types: `Solid`, `Gradient` (both `from`
      and `to`), `Image` (`tint`), and `TextBlock` (`color`). They throw `InvalidArgumentException` on invalid colors.
- Snapshot/cluster-based image comparison testing, including multi-language text fixtures.

## 1.0.0 - 2024-12-21

- initial release

## 1.0.1 - 2024-12-21

- remove default text
- change default font size
