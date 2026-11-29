# Changelog

All notable changes to this project are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Submodule "Facts" of the backend module "Provenance": all facts of a page
  subtree with search, predicate and confidence filters, pagination and an
  edit link to the content element. `ModifyFactOverviewRowEvent` and
  `BeforeFactOverviewRenderedEvent` let other extensions add columns and
  actions.

### Changed

- A fact whose id is already in use is refused instead of renamed, so the
  Fact URI stays the one the editor chose: the "Fact" button of the rich text
  editor answers 409 with a message at the id field, and saving through the
  regular form or any other DataHandler call fails with an error message
  (hook `RefuseTakenFactId`). Ids stay unique
  across the installation, which is stricter than the per-site uniqueness the
  specification asks for.
- `/.well-known/content-provenance/facts/{factId}` resolves the id within the
  requesting site, so duplicates created outside the DataHandler (imports,
  direct SQL) no longer answer 404 on one of the sites.
  `FactRepository::findPublishedById()` takes a site filter as second argument.
- Facts no longer raise the conformance level themselves; the signing
  extension sets it from the finished record.

### Fixed

- `validFrom` and `validUntil` were one day early on servers east of UTC: date
  fields hold midnight in the server time zone and were formatted in UTC.
- Security: the facts endpoint published facts of pages below a hidden or
  access-restricted page (`extendToSubpages`) to anonymous visitors, including
  the quoted words. It now checks every page above the fact's page through
  `PublicPageRepository`.
- Claim identifiers and Web Annotation URLs were relative when the site base
  was relative, such as `/`. They are now absolute, completed from the
  request.
- Labels of the facts field and tab resolve instead of showing raw keys.

### Added

- "Fact" button for CKEditor 5 (RTE preset `provenance`): creates a fact for
  the selected words through a backend AJAX route with the editor's
  permissions.
- Documentation pointing to the manual of the core extension (milestone M7).
- Facts on content elements (milestone M6): data model, page anchors with
  Claim Microdata, `claim` list in the provenance record, Web Annotations
  under `/.well-known/content-provenance/facts/{factId}`, conformance level 4
  together with signing and audit.
- Repository skeleton: composer.json, ext_emconf.php, Services.yaml,
  extension icon, contribution guide (milestone M1).
