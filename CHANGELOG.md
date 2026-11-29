# Changelog

All notable changes to this project are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Command `provenance:registry:challenge` and endpoint
  `/.well-known/content-provenance/registry-challenge`: answer a registry's
  challenge with a response signed by the site key, served for one hour, so a
  registry can issue an identity attestation (draft for the next specification
  version).
- The signed record carries `url`, the page's URL in its language, as required
  by the next specification draft (Annex A.5.2 step 2): a verifier rejects the
  record when it is served from another origin.
- Revision log: each new signed record of a page and language is kept in
  `tx_provenancesigning_revision` with its canonical text and the request
  that produced it (HTML or Markdown); only cached live renders. Backend
  submodule Provenance → Revisions lists them and shows record and text diff.
- Documentation pointing to the manual of the core extension (milestone M7).
- The latest signed record per page and language is stored in
  `tx_provenancesigning_record` for the audit endpoint.
- Signing of the page provenance record (milestone M4): canonical text and
  content hash per Annex A, JCS record canonicalisation, Ed25519 signature,
  written into the cached page. Passes the conformance vectors byte for byte.
- File-based key store with `provenance:keys:generate`, `:rotate` and `:list`;
  retired keys stay published.
- Public keys as JWK under `/.well-known/content-provenance/keys`.
- Repository skeleton: composer.json, ext_emconf.php, Services.yaml,
  extension icon, contribution guide (milestone M1).

### Changed

- The level of a signed record comes from `ConformanceLevel` of the core: L3
  when signed, L4 when the audit endpoint is installed as well, L1 for an
  incomplete record.
- `key` percent-encodes the key id as one path segment, and the key document
  decodes it (specification Section 3.4).
- Conformance vectors refreshed from the conformance repository, adding
  `08-record-media`, `09-record-url` and the fact vectors.

### Fixed

- The `key` URL in signed records was relative when the site base was
  relative, such as `/`, so verifiers could not fetch the key. It is now
  absolute, completed from the request.
