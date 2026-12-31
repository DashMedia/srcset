# srcset

SrcSet makes a 1x and a 2x thumbnail of an image and puts both in your `<img>` tag, using the `srcset` attribute. Screens with twice the pixels then get the sharper image.

The 2x thumbnail is only made when the original image is big enough (see `srcset.min_2x_ratio` below).

Needs MODX 2.8.10 or newer, or MODX 3, and PHP 7.4 or newer.

## Install pThumb as well

SrcSet needs another extra to make the thumbnails. We recommend pThumb, which works on MODX 2.8 and 3. Install it from Extras > Installer in the MODX manager. It answers to the name `phpThumbOf`, so the default setting finds it. The old phpThumbOf extra gives no thumbnails on MODX 3.

If there is no thumbnail snippet, or it gives nothing, SrcSet returns the original image and says so in the MODX error log.

## Usage

As an output modifier:

```html
<img src="[[*tvName:srcset=`w=200`]]">
<img src="[[*tvName:srcset=`w=200&h=100&zc=1`]]">
```

As a snippet, with the options one by one or in `&options`:

```html
<img src="[[srcset? &image=`path/to/image.jpg` &w=`200`]]">
<img src="[[srcset? &image=`path/to/image.jpg` &options=`w=200&h=100&zc=1`]]">
```

Put the tag inside `src="..."`, with double quotes. What comes back closes the `src` and opens the `srcset`:

```html
<img src="/assets/components/phpthumbof/cache/image.1a2b.jpg" srcset="/assets/components/phpthumbof/cache/image.3c4d.jpg 2x">
```

- Give a `w`, an `h` or both, as whole numbers. Without either, the original image comes back, less any slash at the start.
- Other phpThumb options, such as `zc` and `f`, are passed on to the thumbnail snippet.
- `q` sets the quality of the 1x thumbnail for that tag. The 2x one always uses the setting.
- Remote images work with a full address (`https://...`), but not with one that starts with `//`.

## System settings

| Setting | Default | What it does |
|---|---|---|
| `srcset.thumbnail_snippet` | `phpThumbOf` | The snippet that makes the thumbnails. Any snippet that takes phpThumb options should work |
| `srcset.min_2x_ratio` | `2` | How many times bigger than the size asked for the original must be before a 2x thumbnail is made |
| `srcset.compression_1x` | `90` | Quality of the 1x thumbnail, unless the tag has its own `q` |
| `srcset.compression_2x` | `40` | Quality of the 2x thumbnail |

A quality of `0` leaves it to the thumbnail snippet (about 75 with pThumb).

## Image+

SrcSet works with Image+ TVs, versions 2 and 3. The crop chosen in the manager is used, and the size of the crop decides whether there is a 2x thumbnail. If Image+ gives nothing, the thumbnail is made from the whole image.

## Building a package

GitHub Actions builds the package and tests it on MODX 2.8 and 3, on every pull request and every push to `master`. Download `package` from the run's page and unzip it to get the `.transport.zip`. To install it, upload that file in the MODX manager under Extras > Installer.

To build one by hand, with any MODX 2.8 site:

```
php _build/build.php /path/to/modx
```

The version number is in `_build/build.config.php`.

Author: Jason (JayCarney), Jonathan (jonathanhaslett)
Copyright 2018

Official Documentation: https://github.com/DashMedia/srcset

Bugs and Feature Requests: https://github.com/DashMedia/srcset/issues
