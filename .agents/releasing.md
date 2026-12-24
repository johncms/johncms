# Releasing

`.github/workflows/release.yml` builds a release from a pushed tag and leaves it as a draft on
GitHub; a person reads the draft and publishes it.

1. Set `CMS_VERSION` in `config/constants.php` (`10.0` for the tag `10.0.0`, `10.0.1` for `10.0.1`).
2. Replace `Unreleased` in the heading of the version in `CHANGELOG.md` with the date. The section
   becomes the notes of the release.
3. Commit, push, wait for CI.
4. Tag the commit and push the tag: `git tag 10.0.0 && git push origin 10.0.0`.
5. Read the draft under Releases, edit the notes, publish.

A tag with a suffix (`10.0.0-beta.1`) makes a pre-release and may keep `Unreleased`. `CMS_VERSION`
carries the suffix too (`10.0-beta.1`): a site compares versions to know that an update has to be
finished, so a beta that calls itself `10.0` would not notice the final release.

The archive is built by `.github/scripts/build-release.sh`: committed files only, the compiled
assets, `vendor/` without the development packages, `DEBUG` off and `CACHE_CONTAINER` on. It stops
when the version differs from `CMS_VERSION`, a required file is missing or the installer does not
open. A new development file in the root of the repository goes into its list of removed files.

The archive carries its own `AGENTS.md` and `CLAUDE.md`, for the agents of those who build sites:
`.github/release/*.site.md`, with the English documentation they refer to (`docs/en`). When a new
extension point appears, add it to the table there. The build stops on a link to a missing page.

To try the archive without releasing: `make release-build VERSION=10.0.0` (the last commit, into
`dist/`), or run the workflow by hand on GitHub and take the artifact.

Do not push a tag, start the workflow or publish a draft unless the user asked for it.
