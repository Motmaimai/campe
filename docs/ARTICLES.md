# News & articles (SEO)

Public news/guide articles at `/tin-tuc`, written in Filament with a
block-based layout.

## Data

- `article_categories` — name, unique slug, description, sort order.
- `articles` — title, unique slug, excerpt, cover image + alt, optional
  category and branch, `blocks` (JSON list of `{type, data}`), `tags` +
  `tag_slugs`, `status` (`App\Enums\Content\ArticleStatus`), `published_at`,
  SEO fields (`meta_title` ≤ 70, `meta_description` ≤ 170, `og_image_path`,
  `canonical_url` https only, `noindex`), `reading_minutes`, `author_id`.

## Status

`draft` → `scheduled` / `published` → `archived` (transitions on the enum,
enforced by `ArticleService`). A **scheduled** article goes live by itself
when `published_at` passes: the `live()` scope is
`status ∈ {scheduled, published} AND published_at ≤ now()`; no scheduler is
needed. Only draft or archived articles can be deleted.

## Writing (Filament)

**Nền tảng → Tin tức & bài viết** (`ArticleResource`) and **Chuyên mục tin
tức** (`ArticleCategoryResource`), permission `articles.manage` (Super Admin).
Tabs: *Nội dung* (title, slug, excerpt, cover, category, tags), *Bố cục bài
viết* (Filament `Builder`, drag or button reorder, collapse, clone, max 80
blocks) and *SEO*. Header actions preview / publish / schedule / unpublish /
archive / delete all call `ArticleService`, which validates, makes slugs
unique, dedupes tags (max 12), sanitizes blocks, computes reading time
(200 words/min) and audits `article.*`.

Blocks (`ArticleRenderer::TYPES`, views in
`resources/views/public/articles/blocks/`): `hero`, `rich_text`, `image`,
`gallery`, `image_text` (2 columns), `quote`, `booking_cta`, `branch_cards`,
`stay_cards` (accommodation types), `faq`, `video` (YouTube/Vimeo,
click-to-load via youtube-nocookie), `pricing` (running promotions or
manual price rows).

## Public site

- `/tin-tuc` list (9 per page, `?trang=`), `/tin-tuc/chuyen-muc/{slug}`,
  `/tin-tuc/the/{tag}` filters; `/tin-tuc/{slug}` detail.
- Detail: blocks in order, table of contents from h2/h3 and block headings,
  reading time, tags, related articles (same category/tags).
- Detail layout: sticky TOC rail with scrollspy (xl), reading column, and a
  sidebar with the latest articles (`ArticleService::latest`), categories with
  live counts and a booking CTA; previous/next by publish date
  (`ArticleService::adjacent`). Blocks fill the reading column; they never set
  their own page width.
- SEO: `<title>`/description from the SEO fields, canonical (own URL unless
  `canonical_url`), Open Graph `article` with image, JSON-LD `Article` and,
  when FAQ blocks exist, `FAQPage`. Live, indexable articles without an
  external canonical are in the sitemap (`/sitemaps/articles/{page}.xml`, linked from `/sitemap.xml`).
- Drafts and future-dated articles return 404, except to users with
  `articles.manage`, who get a `noindex` preview.

## Security

Rich text is the only `{!! !!}` output: it is sanitized with
`Str::sanitizeHtml` on save **and** again on render, and heading ids are added
by `ArticleRenderer`. Every other block field is escaped with `{{ }}`. Image
paths are on the `public` disk; links in blocks accept only `/path` or
`https://`.
