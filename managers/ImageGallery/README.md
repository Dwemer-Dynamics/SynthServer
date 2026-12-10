# ImageGallery

`Synth\Managers\ImageGallery` serves Control Panel > Data & Tools > Image Gallery (`/ui/?section=control&tab=gallery`,
R13d; it replaced `ui/image_gallery.php` and the `ui/cmd/gallery_*` scripts).

- `ImageGallery`: the files of `data/pictures/gallery` (JPEG, PNG, WebP, GIF and MP4), newest first; uploads (JPEG or PNG
  by extension and by content, at most 20 MB, saved under `uploads/` with a new name); delete. Every path is relative to
  the gallery and confined to it with `realpath`.
- `Reimagine`: sends one gallery picture to an image provider and saves the answer as a new gallery picture. `gpt`
  (image edits, key labelled `openai`), `replicate` (key labelled `replicate`) and `openrouter` (a description, then a new
  picture, key labelled `openrouter`). Each runs only when its button is pressed and is billed by the provider. Keys stay
  on the server; provider errors become fixed messages.

Routes (`api/v1/gallery/files.php`): `GET /api/v1/gallery/files`, `POST /api/v1/gallery/upload` (multipart, field `picture`
and `csrf_token`), `POST /api/v1/gallery/delete` and `POST /api/v1/gallery/reimagine/{gpt|replicate|openrouter}`. Every POST
takes the edit API write gate (LocalAccess, the management guard with origin evidence, `X-Synth-Request: edit-api`) and the
dashboard session token.

The classic page's Animate tool (a short video through Replicate) was not ported.
