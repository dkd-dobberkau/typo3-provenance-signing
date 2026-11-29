# Content Provenance: Signing

Ed25519 signatures for published content, with key generation and rotation.

TYPO3 reference implementation of **Layer 2** of the
[Content Provenance Specification](https://github.com/dkd-dobberkau/content-provenance-spec). Conformance level reached: **L3 Verifiable**.

Optional extension. Requires the core extension [`provenance`](https://github.com/dkd-dobberkau/typo3-provenance).

> **Status: experimental, pre-release.** Milestone M4 of the
> [PRD](https://github.com/dkd-dobberkau/cms-provenance.org/blob/main/docs/prd-typo3-extensions.md)
> is in place. A site using it reaches conformance level L3. Nothing here is
> ready for production use.

## How it works

When TYPO3 has rendered a page and before it is cached, the extension

1. computes the canonical text of the page as defined in Annex A of the
   specification and stores its SHA-256 as `contentHash` in the provenance
   record emitted by the core extension,
2. sets `url` to the page's URL in its language, so the signed record cannot
   be served from another site, sets `key` to the URL of the public key and
   raises `cpsConformance` to 3,
3. canonicalises the record with JCS (RFC 8785) and signs it with Ed25519,
4. writes the signed record back into the page.

The cached page carries the signature, so signing costs nothing per request.
Anyone can verify a page by fetching it, recomputing the canonical text and
checking the signature against the published key. The implementation passes
the [conformance vectors](https://github.com/dkd-dobberkau/content-provenance-conformance)
byte for byte (`Tests/Fixtures/vectors`).

Content that is not cacheable (`USER_INT`) is inserted after signing. Keep it
outside the content area or mark it with `data-cps-ignore`, otherwise the
delivered text no longer matches the signed hash.

### Revision log

Every time a page and language are signed with a record they never had
before, a revision is kept in `tx_provenancesigning_revision`: content hash,
key, level, the full signed record, the canonical text it was signed over and
the request that produced the render (HTML or the Markdown version of
b13/ai-bots-love-markdown, with the requested URL). Only cached renders in the
live workspace for visitors without a frontend login are logged, so previews
and renders for logged-in members stay out.
Re-signing identical bytes after a cache flush adds nothing.

The log is internal: the backend submodule **Provenance → Revisions** lists the
revisions of the selected page and shows one revision with its record and a
diff of its text against the revision before it. Nothing is published. Rows are
never changed or deleted, and there is no cleanup yet; the table grows with
every new record.

## Usage

```bash
vendor/bin/typo3 provenance:keys:generate   # first key
vendor/bin/typo3 provenance:keys:list
vendor/bin/typo3 provenance:keys:rotate     # new key; the old one stays published as retired
vendor/bin/typo3 cache:flush                # re-render and sign pages
```

Keys are stored in `var/provenance-keys/` (extension setting `keyDirectory`),
outside the web root. Secret keys are written with mode 0600; the extension
refuses to use a secret key that other users can read. Never commit or back up
this directory unencrypted.

Public keys are published as JWK:

- `/.well-known/content-provenance/keys` — all keys, including retired ones
- `/.well-known/content-provenance/keys/{keyId}` — one key, as linked from a record's `key`

### Registry challenge

A registry can attest that a site and its key belong to a publisher (identity
attestation, a draft for the next specification version). Before it does, it
issues a nonce and expects an answer signed with the site key:

```bash
vendor/bin/typo3 provenance:registry:challenge did:web:cms-provenance.org:registry <nonce>
vendor/bin/typo3 provenance:registry:challenge --remove   # withdraw it early
```

The answer is served for one hour at
`/.well-known/content-provenance/registry-challenge` and stored in
`var/provenance-registry/`. Use `--site` when there is more than one site and
`--url` when the site base has no host.

## Requirements

- TYPO3 13.4 LTS or 14
- PHP 8.4 or later (uses the built-in HTML5 parser `Dom\HTMLDocument`)
- PHP extensions `sodium` and `intl`

## Installation

Not yet released. Once a first version is tagged:

```bash
composer require cms-provenance/provenance-signing
```

Extension key: [`provenance_signing`](https://extensions.typo3.org/extension/provenance_signing)

## Links

- Project site: <https://cms-provenance.org>
- Specification: <https://github.com/dkd-dobberkau/content-provenance-spec>
- Product requirements (PRD): <https://github.com/dkd-dobberkau/cms-provenance.org/blob/main/docs/prd-typo3-extensions.md>
- Conformance test suite: <https://github.com/dkd-dobberkau/content-provenance-conformance>

## Documentation

Installation, configuration, the editorial guide and verification are
documented in the [manual of the core extension](https://github.com/dkd-dobberkau/typo3-provenance/blob/main/Documentation/Index.rst).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
