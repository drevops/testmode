# Threat model: Testmode
<!-- threat-model-format: 1 -->

## System
Testmode is a contributed Drupal module (`drupal/testmode`) for Drupal 11.4+ and 12 on PHP 8.3+. While a state flag says that tests are running, it narrows configured Views listings and the core taxonomy term overview page. They show only items whose title, name, mail, label or configured field matches configured SQL `LIKE` patterns. It filters views of nodes, terms, users and any other content entity type stored in SQL tables, backed by SQL or Search API.
Sites install it as a development dependency (`composer require --dev drupal/testmode`), and the README says it isn't expected in production. It runs on development, CI and staging sites where Behat tests run (assumed). Such a site can be reachable from the internet (assumed). Each Drupal site is single-tenant.
The Behat context that toggles test mode lives outside this repository, in `drevops/behat-steps` (assumed).
Maintainers release by pushing a version tag on GitHub. `deploy.yml` pushes branches and version tags to the `DEPLOY_REMOTE` repository, which is the Drupal.org project repository (assumed). Drupal.org packages releases from that repository.
`tests/`, `scripts/`, `.github/`, `.ahoy.yml`, `renovate.json`, `THREAT-MODEL.md` and the tooling configuration don't ship: `.gitattributes` marks them `export-ignore`, and Drupal.org packaging honors it (assumed).
The build, lint, test and deploy commands come from the `drevops/eddy-tooling` package, pinned to `~1.5.2` by `scripts/.eddy-tooling-version`. So does the lint and test configuration (`phpcs.xml`, `phpstan.neon`, `rector.php`, `phpunit.xml`, `.twig-cs-fixer.php`), and the repository ejects none of it. The tooling's `phpstan.neon` includes `phpstan-baseline.neon` from the project root, which Drupal.org GitLab CI also reads. The repository has no baseline, so `eddy-assemble` creates an empty one.

## Principals
- P1 Site visitor: an anonymous or authenticated user without administrative permissions. Controls: the pages and views they request, exposed filter values and the titles, names and mail addresses of the content or accounts they may create, such as a registration mail. Trusted for: nothing.
- P2 Pull request contributor: anyone who opens a pull request, from a fork or a branch. Controls: every file in the pull request, including workflows, `scripts/eddy-tooling`, `scripts/.eddy-tooling-version`, tests, and a root file that replaces the tooling's configuration or adds a `phpstan-baseline.neon`. Trusted for: nothing. The `Test` workflow runs their code on `pull_request` with a read-only token. A fork pull request gets no secrets (assumed, GitHub platform behavior).
- P3 Content editor: a user who creates nodes, terms, users or other content entities on a site with Testmode enabled. Controls: entity titles, term names, user mail addresses and the labels or configured field values of other entities that the patterns match. Trusted for: content within their Drupal permissions.
- P4 Upstream publishers: the maintainers of `drevops/eddy-tooling`, Drupal core, the contributed modules that CI resolves without a lock file, the pinned GitHub Actions, the `semgrep/semgrep` image, the Semgrep registry rules and Renovate. Controls: the code and configuration that CI and the deploy job run. Trusted for: the build commands, the lint and test configuration that decide whether CI passes and the `eddy-deploy` command that runs with the deploy SSH key.
- P5 Test runner: Behat or another test harness on a non-production site. Controls: the `testmode.enabled` state flag, through `Testmode::enableTestMode()`, the Drush commands `testmode:enable` and `testmode:disable`, or Drush `state:set` (assumed), and the content the tests create. Trusted for: turning test mode on and off.
- P6 Site administrator: a user with the `administer site configuration` permission, which Drupal core marks as restricted (assumed). Controls: the settings form fields `entity_types][<id>][views|patterns|field`, `list_term`, `search_api_max_items` and `mode`. Trusted for: all site configuration.
- P7 Maintainer: a user with the write, maintain or admin role on the GitHub repository. Controls: pushes to `2.x`, version tags, repository secrets and variables and approval in the `release` environment. Only the maintain and admin roles create version tags, by the `tags` ruleset (assumed). Trusted for: releasing the module.
- P8 Site operator: whoever installs the module and writes `settings.php`. Controls: whether the module is enabled and `$config['testmode.settings']` overrides. Trusted for: everything on the site.

## Assets
- A1 Integrity of the site's listings: while test mode is on, every visitor of a configured view sees only matching items. The defaults configure the administrative `content` view and `user_admin_people`. A flag left on, or set by the wrong principal, hides real content from everyone.
- A2 Entity access on filtered queries: the module adds conditions to queries that already carry access checks. A filter that widens a query instead of narrowing it gives an attacker unpublished or restricted entities.
- A3 The `testmode.settings` configuration and the `testmode.enabled` state flag.
- A4 The deploy SSH key (`DEPLOY_SSH_KEY`) and push access to the Drupal.org repository: whoever pushes there ships code to every site that installs `drupal/testmode`.
- A5 The GitHub workflow tokens: `contents: write` in `draft-release-notes.yml`, `pull-requests: write` in `assign-author.yml`, `security-events: write` and `id-token: write` in `audit.yml` and `CODECOV_TOKEN` in `test.yml`.
- A6 CI as a release gate: `deploy.yml` deploys only after `Test` passes, so the lint and test configuration from `drevops/eddy-tooling` decides what can deploy.

## Wanted
- W1 A path that turns test mode on, keeps it on after it's disabled or serves a filtered listing from cache after the mode changes (assumed). Visitors then lose real content. Where: S1, S2, S3. Why: A1 is the main runtime harm on reachable non-production sites.
- W2 A filter that widens a query or drops an access condition (assumed). A pattern or view name that reaches SQL or the Search API backend as code instead of a bound value (assumed). Where: S1. Why: A2.
- W3 A principal without `administer site configuration` who changes the settings or toggles the mode, or stored markup from the settings that renders unescaped (assumed). Where: S2. Why: A1 and A3.
- W4 Code from a pull request or fork that reaches a secret, a write token, the deploy job or the Drupal.org remote (assumed). Where: S4, S6. Why: A4 and A5.
- W5 A change that loosens the `drevops/eddy-tooling` pin, or lets a new tooling release, lint or test configuration or unpinned action run in CI or the deploy job without review (assumed). Removing or emptying `scripts/.eddy-tooling-version` is 1 example: `scripts/eddy-tooling` then installs the newest release (`*`). Where: S5, S6. Why: P4 code runs with the deploy key and decides the CI gate (A4, A6).
- W6 A change to `deploy.yml` that lets a version tag skip the `release` environment, deploys a tag that isn't on the default branch or rewinds a remote branch (assumed). Where: S6. Why: A4.

## Not wanted

## Validation
- V1 A runtime finding names the principal, the request (route or view machine name) and the test mode state it needs. It traces the path through `src/` to the query, state or render sink.
- V2 A pipeline finding names the triggering event and ref, the principal who controls it, the workflow step and the secret, token or remote that it reaches.
- V3 A tooling finding names the `drevops/eddy-tooling` release that `scripts/.eddy-tooling-version` allows and the file in that release. The repository holds none of the tooling configuration.
- V4 Check runtime findings with `ahoy test`, or with `ahoy test-unit`, `ahoy test-kernel` and `ahoy test-functional`. The Views tests are `tests/src/Functional/*ViewsTest.php`, with fixture views and a Search API index in `tests/modules/testmode_test/`.

## Surfaces
### S1 Query alter hooks
- paths: `src/Hook/TestmodeViewsHooks.php`, `src/Hook/TestmodeTaxonomyHooks.php`, `src/PatternFilter.php`, `src/Testmode.php`, `testmode.services.yml`
- reached by: P1, P3, P5, P6
- input: the view a visitor requests and its exposed filters; the stored view lists, patterns and fields, including the `entity_types` setting keyed by entity type ID (from P6 or P8); the entity titles, names, mail addresses and other matched values (from P1 and P3) that the patterns match.
- invariants:
  - I1 No query changes unless `Testmode::isTestMode()` returns TRUE, and that method reads only the state key `testmode.enabled`. A SQL view gets the `testmode_filter` query tags only in test mode, and only tagged queries are filtered. Enforced: `src/Hook/TestmodeViewsHooks.php` `TestmodeViewsHooks::viewsQueryAlter`, `TestmodeViewsHooks::queryTestmodeFilterAlter`; `src/Hook/TestmodeTaxonomyHooks.php` `TestmodeTaxonomyHooks::queryTaxonomyTermAccessAlter`; `src/Testmode.php` `Testmode::isTestMode`.
  - I2 Patterns reach the database only as the value argument of `condition(..., 'LIKE')`. For a Search API view, `PatternFilter::searchApiItemIds()` runs that condition on the entity data table, and the backend gets only `addCondition('search_api_id', <item IDs>, 'IN', 0)`, never the patterns. The item IDs are the highest matching entity IDs, at most the `search_api_max_items` setting (100 by default). The list includes entities of any status, so a principal who creates more matching entities than the limit after the test content pushes the test items out of the listing (accepted: the listing still shows only matching items). When no item matches, the Search API query is aborted, and the view shows no items. Table, ID, langcode and column names come from `PatternFilter::target()`, which reads the entity type definition and its `DefaultTableMapping`. It accepts only a content entity type with SQL storage and a single-valued text base field stored in the data table, or the base table when there is none, so a configured field name is only a lookup key and names never come from request input. P6 or P8 can point the patterns at any such column, such as the `pass` hash of users, and both are trusted for all site configuration. Enforced: `src/PatternFilter.php` `PatternFilter::target`, `PatternFilter::addCondition`, `PatternFilter::searchApiItemIds`; `src/Hook/TestmodeViewsHooks.php` `TestmodeViewsHooks::viewsQueryAlter`.
  - I3 The module only adds conditions to the query and adds no join, and it removes no condition, tag or access check. A view's patterns form 1 `OR` condition group, which is `AND`ed with the view's filters. On a SQL view or the term overview it's a top-level condition on the alias that `PatternFilter::tableAlias()` finds for the entity data table, and a query without that table stays unfiltered. On a Search API view the item ID condition is in where group 0. Enforced: `src/PatternFilter.php` `PatternFilter::addCondition`, `PatternFilter::tableAlias`; `src/Hook/TestmodeViewsHooks.php` `TestmodeViewsHooks::queryTestmodeFilterAlter`, `TestmodeViewsHooks::viewsQueryAlter`; `src/Hook/TestmodeTaxonomyHooks.php` `TestmodeTaxonomyHooks::queryTaxonomyTermAccessAlter`.
  - I4 Every SQL or Search API view render array carries the `testmode:views` cache tag, and every mode change made through `Testmode::enableTestMode` or `Testmode::disableTestMode` invalidates that tag. The Drush commands `testmode:enable` and `testmode:disable` change the mode through those methods. Every settings save through a `Testmode` setter that changes the stored value invalidates it while test mode is on. A setter whose value equals the stored one saves nothing. A direct write to `testmode.enabled`, such as Drush `state:set`, doesn't invalidate it, so a listing cached in the previous mode can still render. A SQL view's pattern condition is part of the Views results cache key, through the `testmode_filter` query tags. Enforced: `src/Hook/TestmodeViewsHooks.php` `TestmodeViewsHooks::viewsQueryAlter`, `TestmodeViewsHooks::queryTestmodeFilterAlter`; `src/Testmode.php` `Testmode::enableTestMode`, `Testmode::disableTestMode`, `Testmode::saveSetting`, `Testmode::invalidateCaches`.
  - I5 The term overview filter applies only to queries tagged `taxonomy_term_access` on the route `entity.taxonomy_vocabulary.overview_form`, and only when `list_term` is set. Enforced: `src/Hook/TestmodeTaxonomyHooks.php` `TestmodeTaxonomyHooks::queryTaxonomyTermAccessAlter`.
  - I6 A Search API view whose index has no datasource for the entity type of its list stays unfiltered. Enforced: `src/Hook/TestmodeViewsHooks.php` `TestmodeViewsHooks::viewsQueryAlter`.
  - I34 A view listed under an entity type that `PatternFilter::target()` rejects stays unfiltered, and a warning goes to the `testmode` logger channel, so a broken configuration fails open for A1. `PatternFilter::addCondition()` doesn't catch the exception, so a resolution error in `TestmodeTaxonomyHooks` or `queryTestmodeFilterAlter` surfaces. Enforced: `src/PatternFilter.php` `PatternFilter::viewType`, `PatternFilter::addCondition`.
- sinks: `SelectInterface::condition()`, the item ID select in `PatternFilter::searchApiItemIds()`, `SearchApiQuery::addCondition()` and `abort()`, the render cache, the `testmode` logger channel.

### S2 Settings form and module lifecycle
- paths: `src/Form/*.php`, `src/Hook/TestmodeHooks.php`, `testmode.routing.yml`, `testmode.links.menu.yml`, `testmode.install`, `testmode.info.yml`, `config/**`
- reached by: P6, P8
- input: the `entity_types][<id>][views|patterns|field` elements, the checkbox `list_term` and the radios `mode`; `$config['testmode.settings']` overrides in `settings.php`.
- invariants:
  - I7 The route `testmode.admin_settings` requires the `administer site configuration` permission. Enforced: `testmode.routing.yml` `testmode.admin_settings`.
  - I8 The form submits through the Drupal Form API, which checks the form token. Enforced: `src/Form/SettingsForm.php` `SettingsForm` extends `ConfigFormBase`.
  - I9 Stored lists hold trimmed, non-empty strings that match the `sequence` of `string` in the schema. Enforced: `src/Testmode.php` `Testmode::multilineToArray`; `config/schema/testmode.schema.yml` `testmode.settings`.
  - I10 The only raw markup in the form is a literal list built in `buildForm()`. Every other text goes through `t()` with placeholders. Enforced: `src/Form/SettingsForm.php` `SettingsForm::buildForm`.
  - I11 While the flag is set, every page warns users with `administer site configuration` that test mode is enabled. Enforced: `src/Hook/TestmodeHooks.php` `TestmodeHooks::pageBottom`.
  - I12 Uninstalling the module clears the flag. Enforced: `testmode.install` `testmode_uninstall`.
  - I35 The form offers and saves `entity_types` entries only for the SQL-stored content entity types that the entity type manager defines, and validates each entry with `PatternFilter::target()`. Enforced: `src/Form/SettingsForm.php` `SettingsForm::entityTypes`, `SettingsForm::validateForm`, `SettingsForm::submitForm`.
  - I36 `testmode_update_11001` moves the 2.x node, term and user settings into `entity_types` and removes the 2.x keys. The `user` entry keeps the `mail` field, so a listed user view keeps matching mail addresses after the update. An `entity_types` entry that already exists is kept. Enforced: `testmode.install` `testmode_update_11001`.
- sinks: the configuration save of `testmode.settings`, the state key `testmode.enabled`, the form and messenger output.

### S3 Public PHP API
- paths: `src/Testmode.php`, `src/Drush/Commands/*.php`
- reached by: P5, P8
- input: arguments to `Testmode::enableTestMode()`, `toggleTestMode()`, the setters, `matchLike($like_pattern, $subject)` and `multilineToArray()`, from the test harness or other modules; the Drush commands `testmode:enable`, `testmode:disable` and `testmode:status`, run from a shell on the site, which take only the Drush output format options.
- invariants:
  - I13 The mode lives only in the state key `testmode.enabled`, and disabling deletes the key. `Testmode::getInstance()` returns the service of the current container, so it never holds the services of a rebuilt container. Enforced: `src/Testmode.php` `Testmode::setMode`, `Testmode::getInstance`.
  - I14 Every list getter returns an array, or `[]` when the stored value isn't an array, so a wrongly typed override reaches the query hooks as an empty list. Enforced: `src/Testmode.php` `Testmode::getViews`, `getPatterns`, `getField`, `getEntityTypeIds`.
  - I15 The setters write only keys of `testmode.settings`. An entity type ID that isn't a machine name is rejected, so it can't address a nested key. Enforced: `src/Testmode.php` setters, `Testmode::saveEntityTypeSetting`.
  - I31 The Drush commands `testmode:enable` and `testmode:disable` change the mode only through `Testmode::toggleTestMode()`, so they invalidate `testmode:views` (I4). `testmode:status` only reads the mode and the settings. Enforced: `src/Drush/Commands/ModeCommandBase.php` `ModeCommandBase::execute`; `src/Drush/Commands/TestmodeStatusCommand.php` `TestmodeStatusCommand::status`.
- sinks: `preg_match()` in `Testmode::matchLike`, which anchors the pattern to the whole subject, case-insensitively, and quotes every literal character; the configuration save; state.

### S4 CI workflows
- paths: `.github/workflows/test.yml`, `.github/workflows/audit.yml`, `.github/workflows/assign-author.yml`, `.github/workflows/draft-release-notes.yml`, `.github/release-drafter.yml`, `renovate.json`, `composer.json`, `tests/**`
- reached by: P2, P4, P7
- input: the code of a pull request or a push; the dependency releases that CI resolves without a lock file; the action and Semgrep image releases that Renovate proposes; the `p/php` rules that Semgrep downloads on every run.
- invariants:
  - I16 Every workflow sets `permissions: {}` at the top, and each job grants only the permissions it names. Enforced: `.github/workflows/*.yml` top-level and job `permissions`.
  - I17 `Test` runs on `pull_request` with `contents: read`, and every checkout sets `persist-credentials: false`. Enforced: `.github/workflows/test.yml` `on`, `jobs.*.permissions`, `actions/checkout` `with`.
  - I18 Every third-party action is pinned by a full commit SHA. Renovate keeps the digests pinned, with a 3-day minimum release age, and proposes no major updates. Updates to the actions of `deploy.yml` and `draft-release-notes.yml` go in the `deploy` group with automerge off. Enforced: `.github/workflows/*.yml` `uses`; `renovate.json` `pinDigests`, `minimumReleaseAge`, `packageRules`.
  - I19 `Assign author` runs only for pull requests from this repository that `renovate[bot]` didn't open. A Renovate digest update of its action gets no `pull-requests: write` token before review. Enforced: `.github/workflows/assign-author.yml` `jobs.assign-author.if`.
  - I20 `Test` checks the SQLite source against a SHA-256 before it builds it. Enforced: `.github/workflows/test.yml` step `Upgrade sqlite3`.
  - I33 `Audit` runs Scorecard, with `id-token: write`, only on pushes to the default branch, the weekly schedule and branch protection changes, and never in a fork. Its CodeQL and Semgrep job also runs on pull requests, with `security-events: write`. Semgrep runs from an image pinned by digest, which Renovate updates through a `custom.regex` manager. A Semgrep image without a release timestamp skips the 3-day minimum release age, and updates to `audit.yml` automerge. The `p/php` rules aren't pinned (accepted: they only change the code scanning results). Enforced: `.github/workflows/audit.yml` `on`, `jobs.audit-repository.if`, `jobs.*.permissions`, `SEMGREP_IMAGE`; `renovate.json` `customManagers`.
- sinks: the runner shell, `GITHUB_TOKEN` (`contents: write` in `draft-release-notes.yml`, `security-events: write` in `audit.yml`), the OIDC token of the Scorecard job, the code scanning results, `CODECOV_TOKEN`, uploaded artifacts.

### S5 Tooling supply chain
- paths: `scripts/eddy-tooling`, `scripts/.eddy-tooling-version`, `.ahoy.yml`, `.gitattributes`
- reached by: P2, P4, P7
- input: the constraint in `scripts/.eddy-tooling-version`; patches for `drevops/eddy-tooling` in `composer.dev.json` `extra.patches`, a file the repository doesn't have; the releases of `drevops/eddy-tooling`; root files that replace the tooling's configuration.
- invariants:
  - I21 `scripts/eddy-tooling` installs `drevops/eddy-tooling` with the constraint in `scripts/.eddy-tooling-version`. The committed file holds `~1.5.2`, so CI and the deploy job install only 1.5.x releases from 1.5.2 up. Enforced: `scripts/eddy-tooling` `manifest`; `scripts/.eddy-tooling-version`.
  - I22 `scripts/eddy-tooling` installs the newest stable release (`*`) only when `scripts/.eddy-tooling-version` is missing or empty, and then writes `~X.Y.Z` of that release to the file. Enforced: `scripts/eddy-tooling` `manifest`, `pin`.
  - I23 A change to the constraint, the declared patches or the SHA-256 of a local patch file triggers a reinstall. Enforced: `scripts/eddy-tooling` `is_current`, `patch_checksums`.
  - I24 The lint and test configuration comes from the installed `drevops/eddy-tooling` release, and the repository commits no file that replaces it. A root `phpstan-baseline.neon` would add PHPStan ignores to both the build and Drupal.org GitLab CI. Enforced: `vendor/bin/eddy-assemble` from the tooling package, outside the repository.
  - I25 Distribution archives exclude `scripts`, `tests`, `.github` and the tooling configuration. Enforced: `.gitattributes`.
  - I32 `scripts/eddy-tooling` stops before Composer runs when `composer.dev.json` declares a remote patch for `drevops/eddy-tooling` without a valid `sha256` key. composer-patches checks each download against that key. Enforced: `scripts/eddy-tooling` `manifest`, `unpinned_patches`; `cweagans/composer-patches`, outside the repository.
- sinks: the `composer update` that `scripts/eddy-tooling` runs in CI and in the deploy job, the `vendor/bin/eddy-*` commands and the PHPCS, PHPStan, Rector and PHPUnit runs that gate CI.

### S6 Deploy pipeline
- paths: `.github/workflows/deploy.yml`, `RELEASING.md`
- reached by: P4, P7
- input: a `Test` run started by a push to `2.x` or a tag; the tag name; the repository secrets and variables `DEPLOY_SSH_KEY`, `DEPLOY_REMOTE`, `DEPLOY_PROCEED`, `DEPLOY_BRANCH` and `DEPLOY_SSH_KNOWN_HOSTS`.
- invariants:
  - I26 The deploy job runs only when `Test` concluded `success` for a `push` event from this repository. Enforced: `.github/workflows/deploy.yml` `jobs.deploy.if`.
  - I27 A version tag deploys through the `release` environment, which has required reviewers (assumed). The default branch and `.x` branches deploy without review, and `Test` starts on pushes to `[0-9]+.x` branches and tags only. Enforced: `.github/workflows/deploy.yml` `jobs.deploy.environment`; `.github/workflows/test.yml` `on.push`.
  - I28 A tag deploys only when it matches `^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$`, points at the tested commit and is an ancestor of the default branch. Enforced: `.github/workflows/deploy.yml` step `Deploy to Remote`.
  - I29 A branch deploys only while the tested commit is still the branch tip, and runs of a branch deploy 1 at a time. A deploy fails when `DEPLOY_BRANCH` sends the default branch to the name of another existing branch. Enforced: `.github/workflows/deploy.yml` step `Deploy to Remote` and `concurrency`.
  - I30 The job has only `contents: read`, and the checkout keeps no credentials. The push uses pinned host keys with strict host key checking. Enforced: `.github/workflows/deploy.yml` `permissions`, `persist-credentials: false`; `src/eddy-deploy` in the tooling package, outside the repository.
- sinks: the SSH key on the runner and the `git push` to `DEPLOY_REMOTE` by `vendor/bin/eddy-deploy`, which comes from the `drevops/eddy-tooling` release that `scripts/.eddy-tooling-version` allows.

## Global invariants
- G1 No workflow uses `pull_request_target`. The only `workflow_run` consumer, `deploy.yml`, checks the event and the head repository before it checks out code. Enforced: `.github/workflows/*.yml` `on`; `.github/workflows/deploy.yml` `jobs.deploy.if`.
- G2 The module changes data only through Drupal APIs (configuration, state, query builders and cache tags) and stores nothing outside `testmode.settings` and `testmode.enabled`. Enforced: `src/Testmode.php` `Testmode`.
