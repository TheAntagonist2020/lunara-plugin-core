# Lunara Film Core

Private WordPress plugin for Lunara Film core content models and editorial tools.

## Role

This plugin is load-bearing for the live site. It registers and maintains core review/editorial structures used by the active Lunara theme and related custom code.

Do not deactivate it on the live site without first auditing theme/plugin dependencies and confirming graceful fallback behavior.

## Native Fields (0.9.0)

Core 0.9.0 needs no field plugin. Advanced Custom Fields, free or Pro, can
stay inactive or be removed. Core calls none of its functions and hooks none
of its actions or filters. Every meta key and stored shape is the one already
in the database. Nothing is migrated and nothing is renamed.

- **Storage.** `Lunara_Entity_Meta` registers the existing Film Dossier,
  Talent, Ledger Entry and Debrief Studio meta keys with `register_post_meta`.
  `get()`, `get_ids()` and `get_rows()` read post meta; `set()`, `set_ids()`
  and `set_rows()` write it and read it back.
  `get_rows( $movie_id, 'where_to_watch' )` returns rows with `provider_name`,
  `access_type` and `url`, from the stored row shape (a count plus
  `where_to_watch_{i}_{sub}`) or from a plain array. `set_rows()` writes the
  row shape. Older tables over the native editor limit of 100 rows remain
  readable in full and are read-only in the editor. Relationship IDs are stored as strings, the shape the theme's
  filmography query matches. A new URL must start with `https://` or
  `http://`. `get_rows()` returns each cell as it is stored, so the caller
  escapes it: `esc_html()` for text and `esc_url()` for a link. A stored link
  with no scheme (`//host/path` or `www.host/path`) is returned, not dropped.
  Only a link with another scheme, such as `javascript:`, reads as empty.
- **Film Dossier, Talent Profile and Ledger Entry boxes.**
  `Lunara_Entity_Admin` adds one native box to each of the three edit screens.
  Directors and cast are ticked lists with a search box. The backdrop is a
  Media Library image. Where to Watch is a row table. The film and person of a
  Ledger Entry are a select with a search box.
- **Essay Builder.** `Lunara_Essays` is the native reader, writer and editor
  box for essay modules on journal entries, posts and reviews.
  `lunara_get_essay_modules( $post_id )` returns the modules in order, each a
  row with `layout` plus its values. The stored shape is unchanged: the
  ordered layout names in `essay_modules`, each value in
  `essay_modules_{i}_{sub}`. The five layouts are `prose`, `pullquote`,
  `inset_frame`, `video_spread` and `cinema_banner`, twenty modules at most.
  Prose is a plain text or HTML field.
- **Debrief Studio** is a native meta box on the Review editor. It writes the
  same eight keys as before. Each film field is a plain select with a search
  box beside it.
- **Review Intake** applies a draft and harvests an inline Debrief on save
  with plain post meta.
- **Image Studio** stores a Film Dossier backdrop with
  `Lunara_Entity_Meta::set()`. In mode Auto the top of a Review shows the scene
  that was chosen by eye for its film (Oscars Ledger 2.18.0). A backdrop that a
  person uploaded for the film comes before it.

### Save rules for the native boxes

One rule tells an edited control from an untouched one. Each box prints every
control twice: the control the editor sees, and a hidden copy under a second
name that nothing touches (`Lunara_Form_Copy`). The copy is the same kind of
control with the same content, so a browser treats both the same way. The
editor remembers interactions with each control so it can save a return to
the original value after an earlier save on the same page.

- A control that was not edited is not cleaned, not checked and not written.
  An older value that today's rules would refuse stays as it is and raises no
  warning. This holds whatever is stored by then: a form that was loaded
  before Review Intake, the graph builder, an agent or a second tab changed
  the post cannot put the older values back. It holds for the entity boxes,
  the Essay Builder, Debrief Studio, and the Review Controls and Review
  Details inputs (score, year, IMDb ID, Where to Watch, director, runtime,
  studio).
- The copies are the last thing a box prints, with an end marker. A form
  that arrives without them is not complete, and nothing from that box is
  saved. A Review form that was loaded before 0.9.0 has no copies: reload the
  editor once after the update.
- A save with no box nonce changes nothing. A programmatic `wp_update_post()`
  fires `save_post` with no form.
- Autosaves and revisions change nothing. So does a user who cannot edit the
  post, and a second post saved in the same request. This includes the Review
  Controls, Review Details and Image Studio boxes.
- An edited field is written only when its value changed.
- In an edited Where to Watch table and an edited essay, a value the editor
  did not touch keeps its stored text. Only a new or changed value is
  cleaned. In an edited list of directors or cast, a link that is already
  stored is kept, also when its post is gone. Untick it to remove it.
- An empty row table, or an empty essay, deletes the rows it owned and
  nothing else.
- A changed value that cannot be understood (a date, a URL, an IMDb ID, an
  image, a link in the table, a video address in an essay) is refused. The
  old value stays, or the new cell stays empty, and a notice names the field.
- A write that does not read back is reported in a notice. This includes the
  Essay Builder.
- In the Review Controls box, emptying a field that held a value is recorded
  as a deliberate clear, and no importer fills it again. An input that was
  empty and stays empty is not written and not recorded. So a field cannot be
  locked empty by saving it empty: a later import, or the theme's content
  parser on a save with no editor form, may fill it. To keep a field empty,
  enter a value, save, empty it and save again.
- A stored year the list does not offer is shown as an extra option.
- WordPress's own Custom Fields box is taken off the Review, Film Dossier,
  Talent Profile, Ledger Entry, journal and post screens. It lists these keys
  and posts every one back on each save.
- Review Intake harvests a pasted inline Debrief only when the editor saves
  the Review from its Classic Editor form. Quick Edit, Bulk Edit, an autosave
  and a save made by code leave the body and the fields alone. The harvest
  removes the inline Debrief with a second save of the same Review, and the
  form handlers skip that second save.
- `Lunara_Review_Metadata::write()` compares a number field as a number when
  it reads the value back. The theme stores a score as a number, so `4.0`
  reads back as `4`.
- Every box works with no script. The script adds the search, the Media
  Library button, and the add, move and remove buttons.
- The field script and stylesheet load only on the edit screens that use
  them.

### Old data is repaired when it is read

Two kinds of old rows exist. Neither is rewritten in bulk.

- **Relationships stored as integers.** A raw writer once stored
  `directors` and `principal_cast` as integer IDs. The theme and the Debrief
  suggestions find a person's films with a `LIKE` on the quoted ID, which
  misses those rows. `Lunara_Entity_Meta` now widens such a query before it
  runs (`pre_get_posts`), so it matches both shapes.
  `Lunara_Entity_Meta::relationship_clause( 'directors', $person_id )` returns
  the same clause for new code. `get_ids()` reads both shapes. The registered
  sanitizer stores string IDs for every writer from now on, and an edit
  of the list on the edit screen rewrites that one Film Dossier.
- **Review keys that hold an old reference string.** On some Reviews a
  `_lunara_*` row holds `field_lunara_*` instead of the value.
  `Lunara_Review_Metadata::read()` then returns the real value from the
  unprefixed row. It never writes. Every reader in Core uses it: the Review
  Library, graph growth, Image Studio, the artwork audit, the Debrief census
  and the Debrief suggestions.

## Review Editorial Fields

`Lunara_Review_Metadata` is the only path to the fifteen Review scalar keys
(`_lunara_score`, `_lunara_year`, `_lunara_imdb_title_id`, `_lunara_where`,
the three pairing texts, and the four image URLs with their captions).
`read()` resolves an old reference string without writing. `write()` stores
the value in `_lunara_*` and a marker in `__lunara_*`, then reads both back.
An empty value with its marker is an explicit clear, and an importer does not
refill it. Old link and image shapes read as viewing text and image URLs. The
class hooks nothing. Do not delete the `__lunara_*` or unprefixed `lunara_*`
rows: the first marks a clear, the second can be the only copy of a value.

Core 0.8.19 also filtered the field plugin's own reads and writes of these
keys. That filter layer is removed in 0.9.0, because Core no longer hooks a
field plugin at all. If the field plugin is ever turned on again, keep its old
Review field group (`group_lunara_review_unified`) disabled, as it is today.

Review artwork uses a direct TMDB lookup by the saved canonical IMDb ID and
requires an exact identity match before saving `_lunara_tmdb_poster_url` and
`_lunara_tmdb_backdrop_url`. OMDb enrichment remains part of the full Movie
importer, but an OMDb outage no longer blocks artwork. The artwork cache is
separate from full metadata candidates. Review Image Studio offers **Fetch movie artwork now**, which retrieves one saved Review immediately
without submitting the article editor. The Review list also has an **Artwork**
shortcut opening the Images tab directly. Automatic retries keep their cooldown; explicit retries deduplicate
active work. Custom artwork remains protected.

- `Review Spoiler Mode` marks a Review as either spoiler-free or a full-spoiler companion.
- `Full Spoiler Review URL` and `Spoiler Link Label` bridge spoiler-free reviews to companion pieces when manual linking is preferred.
- `IMDb Title ID` lets the active theme auto-pair published full-spoiler companions with spoiler-free reviews that share the same film identity.

## Debrief Contract

Lunara Core owns the Review-side Debrief data contract. A Debrief has exactly
three ordered roles: `theme_echo`, `counter_program`, and `career_context`.
Each role uses its existing fixed movie relationship and note meta keys
(`{role}_movie`, `{role}_note`). `Lunara_Debrief_Contract::read_field()` and
`write_field()` read and write those keys in post meta; a write stores the
value and its reference row, then reads both back. The
contract normalizes the legacy `_lunara_craft_mirror` value to Career Context,
but does not write migrations or change public rendering.

The public theme may consume these hook-free helpers:

- `lunara_debrief_contract_roles()`
- `lunara_debrief_normalize_record()`
- `lunara_debrief_validate_record()`
- `lunara_debrief_get_review_record()`

## Debrief Studio

When the Film Dossier post type exists, the Review editor shows a native
Debrief Studio box with one searchable film picker and one editorial reason
for each fixed role. No field plugin is needed. Incomplete work saves
normally. `ready` and `published` need all three films, all three reasons,
unique companions, and a reviewed film that does not pair with itself.

A native save cannot stop the Review save. If the editor changed the Studio
and `ready` or `published` fails those checks, the changed fields are saved,
the Debrief is stored as `incomplete`, and a notice on the editor lists what
is missing. If the editor changed nothing in the Studio, nothing is written
and the stored status stays. A Published Debrief whose companion film stopped
being public then gets a warning notice only. The theme checks the Debrief
again when it prints it, so it shows again once the film is public. The saved
preview and source-film summary use local WordPress data only.

The Studio saves only the Review its form belongs to. A field that comes back
as the box showed it is left exactly as stored.

The film search is an `admin-ajax.php` action. It needs the Studio search
nonce and the right to edit the Review, and it only reads. The private Movie
importer prints its launcher under each picker through the
`lunara_debrief_studio_movie_field` action.

## Private Movie Importer

Core `0.7.0` adds a private, Review-editor Movie importer beneath each of the
three Debrief Movie selectors. It checks every local `movie` post status and
both current and legacy IMDb identity keys before contacting a provider.
Published and otherwise non-draft local matches stop the remote workflow. One
existing draft can be explicitly enriched without creating a second Movie.

Remote lookup prefers server-side configuration through exact constants or
environment variables. Core 0.8.12 also reuses the existing Academy Awards
TMDB and OMDb settings when Core-specific configuration is absent. No keys are
copied into Core options, editor forms, responses, or caches:

- `LUNARA_OMDB_API_KEY`
- `LUNARA_TMDB_API_TOKEN` (Bearer token, preferred)
- `LUNARA_TMDB_API_KEY` (v3 key); falls back to `AAT_TMDB_API_KEY` / `aat_tmdb_api_key`
- OMDb falls back to `AAT_OMDB_API_KEY` / `aat_omdb_api_key`

TMDB v3 keys authenticate only to the allowlisted TMDB host. Artwork retrieval
works independently of OMDb; the full Movie importer uses both services.

The lookup step performs zero content writes. An administrator must explicitly
confirm the candidate before Core creates or fills a draft Film Dossier. The
repository writes only blank factual fields, preserves curated values and all
non-draft Movies, rejects duplicate identities, revalidates a versioned plan
hash under an atomic IMDb identity lock before writing, and reports recoverable
partial writes without creating a second Movie on retry. It never publishes
automatically.

This foundation imports identity, title, synopsis/excerpt, release date and
year, runtime, genres, countries, content rating, original title, and TMDb ID.
Provider image paths and structured people data are normalized for later
stages, but `0.7.0` does not download media or create Person relationships.
Importer code and assets are not loaded during ordinary public requests.

## Private Review Draft Importer

Uploaded HTML is decoded from its original bytes before Preview or Apply.
UTF-8 and UTF-16 byte-order marks are authoritative; valid UTF-8 is preserved
even when an export retains an obsolete charset label. Windows-1252 punctuation
is repaired without changing intact Unicode text, including emoji and combining
accents. Packaged HTML and Classic Editor Debrief harvesting use the same
server decoding rules. Malformed declared encodings produce a recoverable error
instead of silently replacing characters.

This preserves source text; it does not reconstruct characters already replaced
with `�` in a previously saved file. Use the original document in that case.
The existing structured Review/Debrief format is still required. Older exports
with `REVIEW DETAILS` comments and unstructured Debrief lines need a separate
format conversion before the full draft importer will accept them. Preview
continues to explain structural failures without writing a Review.

Core `0.8.10` makes `_lunara_tmdb_poster_url` the preferred Review card source
in Automatic mode, with usable local and Film Dossier artwork as fallbacks.
Custom and Off choices retain their meaning. Deleted attachment pointers no
longer block a later usable source. The existing theme consumes this resolver
for Review cards and homepage Review artwork; no theme release is required.
Core `0.8.18` keeps that preference but hands the theme the sideloaded copy of
the canonical poster (the Film Dossier thumbnail or the Review featured image
whose source URL is that poster) as an attachment, so the theme can cap its
image-CDN candidates by the measured file; the URL is the answer only when no
local copy exists.

Adding or changing the canonical IMDb meta after the post-save hook now queues
artwork retrieval, including REST-created Reviews. Old queued identities are
rejected before provider work. Provider failures leave a fixed, redacted
explanation in Review Image Studio instead of silently hiding their cause.
This release does not automatically retry the existing review library;
previously missing artwork still needs an explicit retrieval after deployment.

The Debrief Movie lookup dialog no longer nests a form inside the Classic
Review form. Click and Enter perform only lookup, while an unavailable editor
script cannot accidentally submit the Review. The local browser fixture is
`tests/fixtures/movie-import-lookup.php`, served with `php -S 127.0.0.1:8774`.
Its counters and mocked provider never contact production.

Core `0.8.9` adds an always-loaded, read-only bridge for Lunara Site Studio.
`lunara_core_review_studio_admin_url()` opens the Review Library, a new Review,
or an individually authorized Review workspace while returning the same safe
Library fallback for invalid, non-Review, and inaccessible IDs.
`lunara_core_review_studio_status()` reports only plugin version, Review CPT
availability, and supported chooser/new/edit actions. Core also contributes an
inert Review Studio destination when the theme registry filter is present; it
does not copy Review records, drafts, metadata, titles, or credentials.

Core `0.8.8` adds an exact-identity Review Artwork Audit beneath the singular Review menu. It inventories poster/banner coverage without making external calls, then runs a resumable background OMDb/TMDb pass using each Review's canonical IMDb ID. Missing art and previously TMDb-managed attachments can be corrected automatically; custom or unmarked Media Library art is protected and reported as a conflict.

Core `0.8.7` adds a progressively enhanced Review Studio to the Classic Editor.
The article editor remains unchanged, while Review Intake, Film Details,
Debrief Studio, and Review Image Studio become one keyboard-accessible tabbed
workspace directly beneath it. The shell moves the existing field panels in
the browser instead of copying, unregistering, or resaving them, so every
established nonce, parser, field, image control, and save hook retains its
original data contract. If its JavaScript is unavailable, WordPress displays
the original meta boxes in their normal positions.

Core `0.8.6` completes the existing `review` custom post type as a singular
Review editorial workspace without migrating content or changing the public
`/reviews/` archive. WordPress now presents a clearly named Review Library with
poster, film identity, score, Debrief readiness, director, year, sorting, and
filtering controls. Existing Review IDs, permalinks, ACF/Debrief data, images,
taxonomies, revisions, and REST consumers retain the same canonical contracts.

Core `0.8.5` retains the Classic Editor Debrief harvester and adds the Review
Image Studio: Auto / Custom / Off control for five editorial image positions,
native Media Library selection, provider-image localization, and explicit
Review-to-Film-Dossier poster/backdrop sharing. After a Review parser or save
writes a valid IMDb title ID, one cached background provider lookup safely
reuses or creates the draft Film Dossier, fills only blank factual data, and
localizes available poster/backdrop art. Public page requests never call the
movie providers, and existing curated images are never replaced automatically.
Core `0.8.4` turned the existing Classic Editor Debrief harvester into an
immediate editor workflow. When the Review editor contains a valid
`LUNARA DEBRIEF` section, a private read-only preview request fills only empty
Theme Echo, Counter-Program, Career Context, and matching reason controls in the
current form and replaces the saved-only Studio preview with a live preview.
No database write happens during detection. Existing hand-edited values are
preserved, and the normal Update or Publish action performs the established
server-side save, duplicate removal, and verification.

Core `0.8.3` makes Debrief Studio tolerant during composition without weakening
the public contract. Draft Film Dossiers are selectable while a Debrief is
Incomplete, newly imported drafts are selected in-place, and the saved
editorial title/year is checked before either lookup or import. A stale IMDb ID
that resolves to a different film is shown as a conflict and performs no write;
Ready and Published still require three complete, public Film Dossiers.

Core `0.8.2` extends the one-paste Classic Editor workflow to the established
`LUNARA FINAL` review format. Whole-number decimal scores such as `4.0/5` are
valid, reviewed-film identity can come from the structured `LUNARA METADATA`
comment, and empty year, IMDb, director, runtime, studio/distributor, score,
Where to Watch, and Debrief Studio fields are filled on save. Existing curated
values are preserved. The inline Debrief and trailing private Build note are
removed from public article content so Pair It With renders only once.

Core `0.8.1` adds Classic Editor Debrief auto-harvesting. When a saved Review
body contains a valid inline `LUNARA DEBRIEF` module, Core fills empty Debrief
Studio fields, preserves existing curated selections, resolves published local
Movie records by IMDb ID, removes the duplicate inline Debrief from the article
body, and leaves an audit record. This supports the fast editorial workflow:
paste a finished HTML/Markdown-derived review once, save, and let Core port the
three companion-film choices into structured fields.

Core `0.7.4` keeps the Review-owned Debrief Studio available whenever ACF Pro
and the Film Dossier post type are present, even if a later entity-graph filter
changes after Core bootstrap. The Studio now owns its ACF field-group
registration, preventing the Classic Editor from falling back to duplicate
legacy pairing inputs while Film Dossiers remain available. Newly auto-grown
draft dossiers now keep the film title without copying the Review headline's
editorial argument.

Core `0.7.3` gives Debrief Studio and the draft importer one shared rich
Pair It With preview. Saved canonical fields and retained legacy pairings can
show the poster, direct IMDb link, Oscar Ledger status, internal destination,
and editorial reason without migrating data during an editor view. The parser
also accepts the bracketed, bare-ID, full-IMDb-URL, and trailing-ID formats
commonly produced by Lunara HTML, Word, and Google Docs drafts.

Core `0.7.2` adds a draft-only Review editor importer for reference HTML files,
Word `.docx` exports, Google Docs HTML `.zip` exports, and pasted rich HTML.
Preview is read-only. Apply requires an editable saved draft, an empty
persisted body, a current REST nonce, and a clean editor with no unsaved
changes. It never publishes, calls a remote provider, or overwrites existing
Review fields.

Word and Google packages are converted locally in memory with bounded ZIP/XML
readers; no file is written to the server and no document macro, script, or
remote conversion service is executed. Legacy binary `.doc` files are not
accepted directly: save them as `.docx` or HTML first. Rich clipboard paste
from Word or Google Docs captures the browser's `text/html` representation and
uses the same parser as uploaded files.

Supported prose becomes native paragraph, heading, quote, list, separator, or
sanitized HTML blocks. The inline `LUNARA DEBRIEF` section is removed from the
article body and mapped to the three canonical Debrief roles. Published local
Movie records are resolved by IMDb identity; missing or conflicting companions
remain incomplete and editable in Debrief Studio. Unsupported reference credits
are retained in a protected import record rather than mixed into public prose.

The source hash and pending/complete import record make retries idempotent and
repairable. Shortcodes and snippets remain available elsewhere as tactical
tools, but this importer stores the lasting Review source of truth in native
WordPress blocks and structured fields.

## Debrief Census

Core `0.6.3` adds an operator-only WP-CLI census and migration dry run. Both
commands are application-data read-only: they do not update Review content,
Debrief fields, legacy metadata, post status, options, or remote services. Normal
WordPress reads may warm object or metadata caches; the commands never clear
those caches or use them as migration state.

```bash
wp lunara debrief census --post-status=any --format=json
wp lunara debrief migrate --dry-run --post-status=any --format=json
```

The census reports deterministic safety buckets and every canonical Movie
candidate for each legacy IMDb reference. The dry run produces the same
evidence plus a stable plan hash for later reconciliation.

Core `0.6.4` adds two more WP-CLI-only, read-only operator surfaces:

```bash
wp lunara debrief reconcile --post-status=any --format=json
wp lunara debrief suggest --review-id=30263 --format=json
wp lunara debrief suggest --review-id=30263 --role=career_context --limit=6 --format=json
```

`reconcile` turns the census into deterministic queues for unique missing
Movies, every source or companion reference occurrence, legacy conflicts,
auto-migratable Reviews, and shortcode/block retirement review. It carries the
source plan hash and adds a stable pack hash.

`suggest` requires one explicit Review ID. It considers at most 200 published,
publicly renderable local Movies that share a supported source relationship and
returns at most 12 candidates per role.
Career Context may rank shared directors, principal cast, and studios, with
every score contribution returned as structured evidence. Theme Echo and
Counter-Program deliberately return `insufficient_evidence` until controlled
theme and tone metadata exists. Suggestions never write a film selection or
author the editor-owned pairing reason.

There is no Debrief reconciliation apply command in this release. None of
these Debrief CLI services updates
Review content, Debrief fields, legacy metadata, post status, taxonomy terms,
options, transients, or remote services. They are not loaded during public or
editor WordPress requests.

The suggestion service also accepts an optional, already-normalized film
candidate as its third PHP argument. This preserves the useful director bridge
from the former #19 draft without invoking a provider gateway. It applies only
to a uniquely resolved published source with no local director or cast evidence,
and only when Career Context is requested. The candidate IMDb identity must
match the source; at most 20 director records are inspected. Structured TMDb
Person IDs require one exact published local Person match. Legacy name-only
records require one exact title match, with no ambiguous or fuzzy fallback.
The resulting director signal is marked `origin: provider_candidate` and exists
only in the returned report; neither the source film nor saved pairings change.

The normal two-argument CLI stays local-only. No current CLI, Site Studio,
public page or editor path supplies the optional candidate, and this release
does not add a network flag or automatic suggestions. Caller-supplied candidate
data must already exist; the service never fetches or caches it.

## Source Locations

- Local source: `G:\lunara-backups\work\lunara-core`
- Live plugin: `/home/151589083/htdocs/wp-content/plugins/lunara-core`
- Continuity workspace: `C:\Users\silve_i21do49\OneDrive\Desktop\New folder`

## Verification

- Run `php tests/review-draft-encoding-regression.php` for HTML, packaged HTML,
  DOCX, legacy bytes, malformed encodings, and input limits.
- Run `npm ci`, then `node tests/review-draft-import-browser.js` for the real
  file/clipboard Preview and Apply handlers. Set `LUNARA_BROWSER_EXECUTABLE`
  to a local Chrome/Chromium executable if it is not found automatically.
  These browser tests use REST response fixtures; PHP tests exercise parsing
  and modeled WordPress post meta persistence separately.
- Run `node tests/debrief-studio-browser.js` for the native Debrief Studio
  picker, the Review Studio Debrief tab, the importer launcher and the live
  Debrief harvest. It renders the real editor markup with `php`.
- Run `node tests/meta-fields-browser.js` for the field script on the real
  Film Dossier and Essay Builder boxes. It hands the posted form to the real
  PHP save handlers.
- Run `php tests/entity-meta-regression.php` for native field storage.
- Run `php tests/entity-admin-regression.php` for the Film Dossier, Talent
  Profile and Ledger Entry boxes.
- Run `php tests/essay-modules-regression.php` for the Essay Builder reader,
  writer and box.
- Run `php tests/relationship-read-regression.php` and
  `php tests/review-metadata-regression.php` for the read-time repairs.
- Run `php tests/review-form-harvest-regression.php` for one whole Review
  editor save. It loads the plugin, posts the real form and runs every
  `save_post_review` handler in order, including the second save the inline
  Debrief harvest makes.
- Run any of the tests above with `LUNARA_FIELD_PLUGIN=absent` to prove it
  with no field-plugin function defined at all.
- Run `php tests/review-library-identity-regression.php`.
- Run `php tests/core-lifecycle-regression.php`.
- Run `php tests/debrief-contract-regression.php`.
- Run `php tests/debrief-migration-regression.php`.
- Run `php tests/debrief-reconciliation-regression.php`.
- Run `php tests/debrief-suggestions-regression.php`.
- Run `php tests/debrief-studio-regression.php`.
- Run `php tests/graph-growth-identity-regression.php`.
- Run `php tests/movie-entity-schema-regression.php`.
- Run `php tests/movie-identity-lock-regression.php`.
- Run `php tests/movie-import-contract-regression.php`.
- Run `php tests/movie-importer-provider-regression.php`.
- Run `php tests/movie-importer-security-regression.php`.
- Run `php tests/movie-importer-regression.php`.
- Run `php tests/movie-import-admin-regression.php`.
- Run `php tests/review-draft-parser-regression.php`.
- Run `php tests/review-draft-document-regression.php`.
- Run `php tests/review-draft-import-admin-regression.php`.
- Run `php tests/review-workspace-regression.php`.
- Run PHP lint on `lunara-core.php`.
- Confirm the WordPress plugins screen shows `Lunara Film Core` active.
- Confirm public Review routes and admin Review edit screens still load.
- Flush rewrite rules after activation/deactivation tests only in a controlled environment.
