# Fonts embedded in Word exports

Word files exported by Roleprint carry the template's fonts, so they look the same on computers that do not have them installed. Both fonts are licensed under the SIL Open Font License 1.1, which permits embedding in documents (see the `OFL-*.txt` files).

| File | Font | Notes |
|---|---|---|
| `Inter-400.ttf`, `Inter-700.ttf` | Inter (regular, bold) | Subset of the files in `public/assets/fonts` to Latin, Greek, Cyrillic, punctuation and common symbols, without hinting, to keep exports small. |
| `SourceSerif4-400.ttf`, `SourceSerif4-700.ttf` | Source Serif 4 (regular, bold) | Unmodified: the license reserves the name "Source", so these are not subset. |

The Inter subset was made with fontTools:

    pyftsubset Inter-400.ttf --unicodes="U+0020-007E,U+00A0-024F,U+0300-036F,U+0370-03FF,U+0400-04FF,U+1E00-1EFF,U+2000-206F,U+20A0-20CF,U+2100-214F,U+2190-21FF,U+2212,U+2022,U+25CF,U+25CB,U+2713,U+2714" --layout-features='kern,liga,calt,ccmp,locl,mark,mkmk' --no-hinting --desubroutinize --name-IDs='*' --name-legacy --name-languages='*'

`../icon-masks.json` holds 48×48 alpha masks of the contact icons (from the Lucide-style outlines in `ResumeRenderer::ICONS`); exports colour them to the template's accent as PNG images.
