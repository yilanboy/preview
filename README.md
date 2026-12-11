# Preview

A simple package to generate a preview image.

## Installation

Install the package with composer.

```bash
composer require yilanboy/preview
```

Then create an image generator.

```php
use Yilanboy\Preview\Canvas\Solid;
use Yilanboy\Preview\Canvas\Enums\Margin;
use Yilanboy\Preview\Canvas\Enums\Format;
use Yilanboy\Preview\Canvas\Enums\Size;
use Yilanboy\Preview\Generator;
use Yilanboy\Preview\Text\Enums\Font;
use Yilanboy\Preview\Text\Enums\FontSize;
use Yilanboy\Preview\Text\TextBlock;

new Generator()
    ->size(Size::OpenGraph)
    ->margin(Margin::Medium)
    ->format(Format::PNG)
    ->background(new Solid('#777bb3'))
    ->title(new TextBlock(
        text: 'Preview',
        color: 'white',
        fontSize: FontSize::Large,
        font: Font::Inter,
    ))
    ->description(new TextBlock(
        text: 'A simple PHP package to create preview image',
        color: 'white',
        fontSize: FontSize::Small,
        font: Font::Inter,
    ))
    ->output();
```

This code will display the following image on the web page.

![preview](images/preview.png)

## Examples

The most common use for this package is generating an [Open Graph](https://ogp.me) image — the
preview card shown when a link is shared on social media. Instead of designing one by hand for every
blog post, generate it from the post's own title and description. (`Generator` defaults to
`Size::OpenGraph`, so the dimensions are already right.)

### Laravel

**Serve it on the fly.** Point a route at each post and render the image straight to the response:

```php
use App\Models\Post;
use Yilanboy\Preview\Canvas\Enums\Format;
use Yilanboy\Preview\Canvas\Gradient;
use Yilanboy\Preview\Generator;
use Yilanboy\Preview\Text\Enums\FontSize;
use Yilanboy\Preview\Text\TextBlock;

Route::get('/posts/{post}/og.png', function (Post $post) {
    $format = Format::PNG;

    $image = new Generator()
        ->format($format)
        ->background(new Gradient(from: '#1e3a8a', to: '#9333ea'))
        ->title(new TextBlock(text: $post->title, color: 'white', fontSize: FontSize::Medium))
        ->bytes();

    return response($image, 200, [
        'Content-Type' => $format->mimeType(),
    ]);
})->name('posts.og');
```

Then reference the route in your page's `<head>` so social platforms pick it up:

```html
<meta property="og:image" content="{{ route('posts.og', $post) }}" />
```

**Or generate it once, ahead of time.** If you'd rather not render on every request, build the image
when a post is published and save it to disk, then serve the static file:

```php
$image = new Generator()
    ->background(new Gradient(from: '#1e3a8a', to: '#9333ea'))
    ->title(new TextBlock(text: $post->title, color: 'white', fontSize: FontSize::Medium))
    ->bytes();

Storage::put("images/posts/{$post->id}/og.png", $image);
```

## Canvas

### Size

Pick a preset that matches where the image will be embedded. `Generator` defaults to `Size::OpenGraph`.

```php
use Yilanboy\Preview\Canvas\Enums\Size;

$generator->size(Size::Square);
```

| Preset      | Dimensions  | Where it's used                       |
| ----------- | ----------- | ------------------------------------- |
| `OpenGraph` | 1200 × 630  | Facebook, generic Open Graph previews |
| `Square`    | 1080 × 1080 | Instagram, LinkedIn square posts      |
| `Landscape` | 1920 × 1080 | 16:9 landscape, slide / hero images   |
| `Portrait`  | 1080 × 1920 | 9:16 vertical, stories and reels      |
| `YouTube`   | 1280 × 720  | YouTube video thumbnails              |

If no preset fits, set the width and height yourself. Both must be at least `1`, otherwise an
`InvalidInput` exception is thrown. `size()` and `dimensions()` set the same canvas size, so the last call wins.

```php
$generator->dimensions(width: 800, height: 418);
```

### Margin

Text is inset from the canvas edges by a fixed pixel margin. `Generator` defaults to `Margin::Medium` (60px).

```php
use Yilanboy\Preview\Canvas\Enums\Margin;

$generator->margin(Margin::Large);
```

| Preset       | Pixels |
| ------------ | ------ |
| `None`       | 0      |
| `Small`      | 30     |
| `Medium`     | 60     |
| `Large`      | 90     |
| `ExtraLarge` | 120    |

### Backgrounds

`Generator::background()` accepts anything implementing the `Background` interface. Three implementations ship with the
package.

**Solid** — a flat color.

```php
use Yilanboy\Preview\Canvas\Solid;

$generator->background(new Solid('#777bb3'));
```

**Gradient** — two colors interpolated across the canvas.

```php
use Yilanboy\Preview\Canvas\Gradient;
use Yilanboy\Preview\Canvas\Enums\GradientDirection;

$generator->background(new Gradient(
    from: '#1e3a8a',
    to: '#9333ea',
    direction: GradientDirection::Diagonal,
));
```

`GradientDirection` cases: `Vertical` (default) · `Horizontal` · `Diagonal`.

**Image** — render a bitmap behind your text.

```php
use Yilanboy\Preview\Canvas\Image;
use Yilanboy\Preview\Canvas\Enums\ImageFit;

$generator->background(new Image(
    path: __DIR__.'/cover.jpg',
    fit: ImageFit::Cover,
    opacity: 0.6,
    tint: '#000000',
));
```

`ImageFit` cases: `Cover` (default) · `Contain` · `Stretch` · `Tile`.

`opacity` is a float between `0.0` and `1.0` (default `1.0`). When `opacity < 1.0`, the canvas is filled with `tint`
first so the tint color shows through the partially transparent image — use it to darken or wash the background. `tint`
defaults to `#000000`.

See all three modes interactively in the playground (next section).

## Text

### TextBlock

`TextBlock` is a `final readonly` class, so it's immutable. Every constructor
argument is named and defaulted — to vary a field, construct a new instance:

```php
$base = new TextBlock(text: 'Hello');
$red  = new TextBlock(text: 'Hello', color: 'red');
$big  = new TextBlock(text: 'Hello', fontSize: FontSize::Huge);
```

If no `FontSize` preset fits, pass a custom size in pixels instead. It must be at least `1`, otherwise an
`InvalidInput` exception is thrown.

```php
$custom = new TextBlock(text: 'Hello', fontSize: 42);
```

Available customization enums live under `Yilanboy\Preview\Text\Enums`:

| Enum         | Cases                                                                                                                                                                                                                                     |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Font`       | `Inter` · `InterMedium` · `Roboto` · `RobotoMedium` · `JetBrainsMono` · `JetBrainsMonoMedium` · `NotoSans` · `NotoSansMedium` · `NotoSansSC` · `NotoSansSCMedium` · `NotoSansTC` · `NotoSansTCMedium` · `NotoSansJP` · `NotoSansJPMedium` |
| `FontSize`   | `ExtraSmall` (24) · `Small` (32) · `Medium` (50) · `Large` (64) · `ExtraLarge` (80) · `Huge` (100)                                                                                                                                        |
| `Alignment`  | `Left` · `Center` · `Right`                                                                                                                                                                                                               |
| `Position`   | `Top` · `Center` · `Bottom`                                                                                                                                                                                                               |
| `LineHeight` | `Tight` (1.0) · `Snug` (1.1) · `Normal` (1.25) · `Relaxed` (1.45) · `Loose` (1.7)                                                                                                                                                         |

### Fonts & On-Demand Downloading

To keep the package installation lightweight, font files are **not bundled** within the package archive.
Instead, fonts are downloaded on demand upon first use and cached locally.

> [!NOTE]
> **First-use Network Requirement**: When you render text with a font for the first time, the library downloads the
> `.ttf` file from the remote CDN. Once downloaded, subsequent renders load the font directly from the local cache with
> zero network overhead.

All 14 font presets are static TrueType instances released under SIL OFL, with separate files per weight because GD
cannot select a weight from a variable font: each family provides a Regular (400) and a Medium (500) variant (the
`*Medium` cases).

- `NotoSansTC`: Latin + Traditional Chinese
- `NotoSansSC`: Latin + Simplified Chinese
- `NotoSansJP`: Latin + Japanese
- `NotoSans`, `Inter`, `Roboto`, `JetBrainsMono`: Latin-only

> Currently, the text supports English, Chinese (Traditional and Simplified), Japanese, and Korean.

#### Configuring Font Storage Path

By default, fonts are cached in the system temporary directory (`sys_get_temp_dir() . '/yilanboy-preview/fonts'`, such
as `/tmp/yilanboy-preview/fonts`).

If you need to customize the font storage path (for example, to persist fonts across deployments, store them in your
project's storage directory, or use a mounted volume), you can configure it via `FontStorage::setStoragePath()`:

```php
use Yilanboy\Preview\Text\FontStorage;

FontStorage::setStoragePath('/path/to/custom/fonts');
```

#### Pre-Warming Fonts (Offline / CI / Docker)

If your production environment has restricted network access (e.g., private VPC, air-gapped server) or you want to avoid
first-request download latency, you can pre-download fonts during your Docker build or deployment step:

```php
use Yilanboy\Preview\Text\Enums\Font;
use Yilanboy\Preview\Text\FontStorage;

// Download a specific font
FontStorage::download(Font::NotoSansTC);

// Or pre-download all fonts
FontStorage::downloadAll();
```

In a `Dockerfile`:

```dockerfile
RUN php -r "require 'vendor/autoload.php'; \Yilanboy\Preview\Text\FontStorage::downloadAll();"
```

#### Custom CDN Base URL

Fonts are downloaded by default from jsDelivr CDN, pinned to a fixed commit of this repository's `fonts/` directory.
Every downloaded file is checked against a SHA-256 hash built into the package; a mismatch throws a `RenderFailure` and
nothing is saved. You can configure a custom base URL or internal mirror, which must serve byte-identical copies of the
files in `fonts/`:

```php
use Yilanboy\Preview\Text\FontStorage;

FontStorage::setBaseUrl('https://my-internal-cdn.example.com/fonts');
```

### Alignment

`Alignment` controls how each line is positioned horizontally within the margins. `TextBlock` defaults to
`Alignment::Left`.

```php
use Yilanboy\Preview\Text\Enums\Alignment;
use Yilanboy\Preview\Text\TextBlock;

$generator->title(new TextBlock(
    text: 'Preview',
    alignment: Alignment::Center,
));
```

### Position

`Position` controls where the text block is anchored vertically within the margins (`Top`, `Center`, or `Bottom`).
`TextBlock` defaults to `Position::Center`. When multiple blocks share the same `Position` (such as a `title` and
`description`), they are stacked in order and anchored as a single group so they never overlap.

```php
use Yilanboy\Preview\Text\Enums\Position;
use Yilanboy\Preview\Text\TextBlock;

$generator->title(new TextBlock(
    text: 'Preview',
    position: Position::Top,
));
```

### Line Height

When text wraps to multiple lines, `LineHeight` controls the spacing between them. The multiplier scales the font's
natural single-line box (`1.0×` is single spacing with no overlap). `TextBlock` defaults to `LineHeight::Normal`
(`1.25×`).

```php
use Yilanboy\Preview\Text\Enums\LineHeight;
use Yilanboy\Preview\Text\TextBlock;

$generator->description(new TextBlock(
    text: 'A longer description that wraps to multiple lines for demonstration purposes.',
    lineHeight: LineHeight::Loose,
));
```

| Preset    | Multiplier |
| --------- | ---------- |
| `Tight`   | 1.0×       |
| `Snug`    | 1.1×       |
| `Normal`  | 1.25×      |
| `Relaxed` | 1.45×      |
| `Loose`   | 1.7×       |

### Custom Fonts

The `font` argument also accepts a filesystem path to your own font file, instead of a preset `Font` case.

```php
use Yilanboy\Preview\Text\TextBlock;

new TextBlock(
    text: 'Hello',
    font: __DIR__.'/fonts/MyFont.ttf',
);
```

TrueType (`.ttf`) and OpenType (`.otf`) single-font files are supported (font collections such as `.ttc` are excluded). A path is accepted only when **all** of the following hold:

- the file exists and is readable;
- the file's first 4 bytes are a supported `sfnt` header (`0x00010000`, `OTTO`, or `true`);
- GD (`imagettfbbox`) can load and measure the font without errors.

If the path is not a valid font file, the constructor throws an `InvalidInput` exception with the message
`The font path is not a valid font file`. Validation runs in the constructor, so an invalid `TextBlock` can
never exist — construction fails fast.

> **Security:** the font path is read straight off disk and is treated as trusted input. It must come from you, the
> developer — never from unsanitised end-user input, which would enable arbitrary file reads and file-existence
> probing.

## Output

There are three ways to produce the final image:

- `output()` renders it, sets the HTTP `Content-Type` header from the format's MIME type, and writes the bytes straight
  to the response. This is convenient for plain PHP scripts; in frameworks like Laravel or Symfony, prefer `bytes()` and
  return a framework response instead.
- `save($path)` renders it and writes the bytes to a file.
- `bytes()` renders it and returns the encoded bytes as a string, which is useful for framework responses or object
  storage.

```php
$generator->output();            // serve in the HTTP response
$generator->save('preview.png'); // write to a file
$image = $generator->bytes();    // return encoded image bytes
```

`format()` selects the encoding. `Format` has three cases — `PNG` (default), `JPEG`, and `WEBP`.

```php
use Yilanboy\Preview\Canvas\Enums\Format;

$generator->format(Format::JPEG);
```

`quality()` changes the output quality for lossy formats (`JPEG` and `WEBP`). It accepts values from `0` to `100`.

```php
$generator
    ->format(Format::WEBP)
    ->quality(85);
```

> **Note:** `quality()` does not apply to `PNG`. PNG compression is lossless, so changing compression affects encoding
> speed and file size, not visual image quality.

> **Note:** the format set via `format()` always wins — `save()` does **not** look at the file extension. The configured
> format is the single source of truth, so `format(Format::JPEG)->save('preview.png')` writes JPEG bytes into a file
> named `preview.png`. Keep the extension and format in sync yourself.

## Exceptions

Everything the library throws lives under `Yilanboy\Preview\Exceptions`. Invalid input (bad colors, font paths,
dimensions, etc.) throws `InvalidInput`, and render-time GD failures throw `RenderFailure`. Both implement the
`PreviewException` marker interface and still extend their SPL parents (`InvalidArgumentException` /
`RuntimeException`), so existing catch blocks keep working.

```php
use Yilanboy\Preview\Exceptions\PreviewException;

try {
    $generator->save($path);
} catch (PreviewException $e) {
    // anything this library threw
}
```

## Start a Local Server to Show the Image

There is a `playground.php` file in `examples` folder. Start a local server to open an interactive form where you can
edit the title, description, font, and font size, switch between **Solid / Gradient / Image** backgrounds, preview
gradients live via CSS, and tweak image opacity and tint with sliders.

```bash
php -S localhost:8000 examples/playground.php
```

Then open your browser and visit [localhost:8000](http://localhost:8000).

## Development

Run tests:

```bash
composer tests
```

Format code with Pint (only dirty files):

```bash
composer fmt
```

Run all checks (Pint + PHPStan):

```bash
composer check
```

### Snapshot Testing

The image tests use snapshot testing: each test generates a PNG and compares it against a stored reference image in
`tests/Fixtures/images/`. The comparison is tolerant rather than pixel-exact — it ignores anti-aliasing noise that differs
between macOS and Linux FreeType builds, while still catching real rendering changes (different text, color, or layout).

When you make an intentional change to rendering output, regenerate the fixtures by setting the `UPDATE_SNAPSHOTS`
environment variable (any non-empty value other than `0` works):

```bash
UPDATE_SNAPSHOTS=1 composer tests
```

Each snapshot test detects the variable and overwrites its fixture in `tests/Fixtures/images/` with the freshly generated
image. Always open the regenerated PNGs and confirm they look correct before committing — once a fixture is updated,
it becomes the new source of truth.
