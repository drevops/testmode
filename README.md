<div align="center">
  <a href="https://www.drupal.org/project/testmode" rel="noopener">
  <img width=500px src=".github/assets/logo.png" alt="Testmode logo"></a>
</div>

<h1 align="center">Testmode</h1>

<p align="center"><strong>Hide real content from Drupal tests</strong></p>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/testmode.svg)](https://github.com/drevops/testmode/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/testmode.svg)](https://github.com/drevops/testmode/pulls)
[![Build, test and deploy](https://github.com/drevops/testmode/actions/workflows/test.yml/badge.svg)](https://github.com/drevops/testmode/actions/workflows/test.yml)
[![codecov](https://codecov.io/gh/drevops/testmode/graph/badge.svg)](https://codecov.io/gh/drevops/testmode)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/testmode)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-orange.svg)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/drevops/testmode/badge)](https://scorecard.dev/viewer/?uri=github.com/drevops/testmode)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/18454/badge)](https://www.bestpractices.dev/projects/18454)

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11](https://img.shields.io/badge/Drupal-11-006AA9.svg)
![Drupal 12](https://img.shields.io/badge/Drupal-12-004B7A.svg)

[![Vortex Ecosystem](https://img.shields.io/badge/%F0%9F%8C%80-Vortex%20Ecosystem-2C5A68?style=for-the-badge&labelColor=65ACBC)](https://github.com/drevops/vortex)

</div>

---

**Testmode** stops existing site content from breaking tests that run against a site with real data. In test mode, the listings you pick show only the items that match your filters, such as nodes whose title starts with `[TEST]`. Existing content that matches a filter stays visible, so write conditions that only test content matches. Install Testmode on development and test sites only.

## Features

- **Filters you build** - A filter keeps the items of 1 entity type that match all of its conditions. When several filters apply to a listing, an item stays if it matches any of them.
- **Conditions on fields** - Match base fields, fields you added, multi-value fields and fields of a referenced entity, with operators that fit each field.
- **Views and Search API** - A filter applies to the views you pick, including views on a Search API index. A taxonomy term filter can also cover the core terms overview page.
- **Preview** - The filter form counts the items that the conditions match and lists the newest 10.
- **Drift check** - The settings page, the status report and `drush testmode:check` report filters that name a field, bundle or view the site doesn't have.
- **Test-only configuration** - Config overrides that you declare in `settings.php` apply only while test mode is on, such as a lower spam protection time limit.
- **Stray test mode warning** - Administrators see a warning on every page while test mode stays on.
- **Drush commands** - `testmode:enable`, `testmode:disable`, `testmode:status` and `testmode:check` control and report test mode from a terminal.

## Installation

```bash
composer require --dev drupal/testmode
drush pm:install testmode
```

## Post-installation

Testmode installs 3 filters:

| Filter | Entity type | Applies to | Condition |
|---|---|---|---|
| **Test content** | Content | The `content` view | **Title** matches pattern `[TEST%` |
| **Test terms** | Taxonomy term | The terms overview page | **Name** matches pattern `[TEST%` |
| **Test users** | User | The `user_admin_people` view | **Email** matches pattern `%example%` |

The settings page needs the `administer site configuration` permission. To add a filter:

1. Go to **Configuration > Development > Testmode** at `/admin/config/development/testmode`.
2. Click **Add filter**.
3. Enter a **Name**.
4. Choose the **Entity type** of the items to filter, such as **Content (node)**. The rest of the form loads for that entity type.
5. Under **Applies to**, check the views to filter. The list shows the views of the entity type, including views on a Search API index that holds it.
6. Optional: In **Other views or wildcards**, enter more view machine names, 1 per line. `*` matches any characters, so `*` alone matches every view of the entity type and `media_*` matches every view whose name starts with `media_`. A view that doesn't exist yet, such as one that a test module installs, goes here too.
7. Optional: In **Exclude**, enter the views to leave unfiltered, with the same wildcards.
8. Under **Conditions**, choose the field to match. For an entity type with a label field, the first condition starts on that field, such as `title`. To match another field, type part of its name and pick a suggestion, such as **Authored by (uid) → User: Email**.
9. Choose the operator and enter the values.
10. Optional: Click **Add condition** to add another condition.
11. Optional: Click **Preview matches** to see how many items the conditions match.
12. Click **Save**.

To change, copy or remove a filter, click **Edit**, **Duplicate** or **Delete** in its row of the **Filters** table. To turn a filter off and keep it, clear **Enabled** on its form. On a Taxonomy term filter, **Also filter the terms overview page** covers the term list page of each vocabulary.

An item must match all the conditions of a filter. Each condition names a field of the entity type, or a field of an entity that a reference field points to, such as **Authored by → Email**. Password fields and fields without a database column can't be matched. A multi-value field matches when any of its values matches. The operators work like this:

| Operator | Values | The condition is true when |
|---|---|---|
| **contains**, **starts with**, **ends with** | Text, 1 per line. `%` and `_` match themselves | Any value contains, starts with or ends with any entry |
| **doesn't contain** | Text, 1 per line | No value contains any entry, or the field is empty |
| **matches pattern** | MySQL `LIKE` patterns, such as `[TEST%` | Any value matches any pattern |
| **doesn't match pattern** | MySQL `LIKE` patterns | No value matches any pattern, or the field is empty |
| **is** | Exact values. Bundles, booleans and list fields show checkboxes, and reference fields suggest entities as you type their names | Any value equals any entry |
| **is not** | Exact values | No value equals any entry, or the field is empty |
| **is empty**, **is not empty** | None | The field has no value, or has a value |
| **is less than**, **is at most**, **is greater than**, **is at least** | 1 number | Any value compares as stated |
| **is between** | 2 numbers: the minimum, then the maximum | Any value is in the range, both ends included |
| **is newer than**, **is older than** | 1 date or a time relative to now, such as `2026-01-31` or `-1 hour` | Any value is after or before that time |

Each field offers only the operators that fit it:

| Field | Operators |
|---|---|
| Text, such as **Title** or **Email** | The text operators, **is**, **is not** and the empty checks |
| Number, such as **ID** | **is**, **is not**, the comparisons, **is between** and the empty checks |
| Timestamp or date, such as **Authored on** | **is newer than**, **is older than** and the empty checks |
| Boolean, such as **Published** | **is** and **is not** |
| Bundle, such as **Content type** | **is**, **is not** and the pattern operators |
| List | **is**, **is not**, the pattern operators and the empty checks |
| Reference, such as **Authored by** | **is**, **is not** and the empty checks |

To keep only what a test run created, use **Authored on** is newer than `-1 hour`. The time is relative to each request, so the listing keeps up as the test runs. In test mode, a view that such a filter applies to isn't render cached.

To match either of 2 values on 1 field, enter both values in 1 condition. To keep test articles and QA pages in 1 listing, add 2 filters. The first has **Content type** is **Article** and **Title** matches pattern `[TEST%`. The second has **Content type** is **Basic page** and **Code** starts with `QA-`.

The **General** section of the settings page holds the settings that apply to every filter: **Test mode** and **Maximum matching items for Search API views**.

### Configure filters in settings.php

Each filter is a configuration item named `testmode.filter.<filter ID>`. Override its values in `settings.php`:

```php
$config['testmode.filter.node_title']['conditions'][0]['values'] = ['[TEST%', '[QA%'];
$config['testmode.filter.node_title']['applies_to']['include'] = ['content', 'frontpage'];
$config['testmode.filter.taxonomy_term_name']['applies_to']['terms_overview'] = FALSE;
$config['testmode.filter.user_mail']['status'] = FALSE;
$config['testmode.settings']['search_api_max_items'] = 50;
```

An override can only change a filter that exists. To add a filter, use the settings page or import its configuration. Drupal merges an overridden list by position, so an override with 2 views leaves the third view of the stored list in place.

### Override configuration in test mode

Configuration meant for real visitors can break a test run, such as a spam protection time limit that rejects fast form submissions. Declare test values for that configuration in `settings.php`, and Testmode applies them only while test mode is on:

```php
$settings['testmode_config_overrides']['honeypot.settings']['time_limit'] = 0;
$settings['testmode_config_overrides']['system.site']['mail'] = 'qa@example.com';
$settings['testmode_config_overrides']['system.site']['page']['front'] = '/node';
```

Each entry takes the shape of a `$config` override: the config name, then the keys, then the value. Testmode applies each value as written, without a schema check, so copy the key names from the stored configuration. An entry whose value isn't an array is ignored.

The overrides apply from the next request after test mode turns on, and stop after it turns off. Turn test mode on and off with the settings page, the Drush commands, the `Testmode` service or the `@testmode` tag of Behat Steps 4.3 or later. Each of them clears the cached pages that carry the cache tags of an overridden config object. [Cached views](#cached-views) describes these tags.

Testmode keeps the overrides out of the stored configuration, so `drush config:export` writes the stored values. A `$config` override of the same key in `settings.php` takes precedence over a Testmode override.

While test mode is on, the settings page lists each overridden key and its value under **Config overrides**, read-only. Administrators see every value there, so keep secrets such as an SMTP password out of the overrides.

### Upgrade from 2.x

Run `drush updatedb` after you update to 3.x. The update writes the 2.x settings into the 3 installed filters:

- `views_node`, `views_term` and `views_user` each become the views that the filter of that type applies to.
- `pattern_node`, `pattern_term` and `pattern_user` become the values of each filter's condition, on the field that 2.x matched: the node title, the term name and each user's email.
- **Include Taxonomy Terms Overview** becomes the terms overview option of the Test terms filter.

A type without 2.x patterns gets a disabled filter, because 2.x left its views unfiltered. Then update the code and settings that used the 2.x names:

- Replace `$config['testmode.settings']['views_node']` and the other 2.x keys in `settings.php` with the filter keys that [Configure filters in settings.php](#configure-filters-in-settingsphp) shows. Drupal ignores an override of a key that doesn't exist, so a stale override leaves its views unfiltered.
- Replace `getNodeViews()`, `setNodeViews()` and the other per-type methods of the `Testmode` service with the methods of a filter, as in `Testmode::getInstance()->getFilter('node_title')?->setInclude(['content'])->save()`.
- Replace `invalidateCahes()` with `invalidateCaches()`, and `getListTerm()`, `setListTerm()` and `setTermsList()` with `includesTermsOverview()` and `setTermsOverview()` of the Test terms filter.
- Read `filters` in the JSON output of `drush testmode:status`, in place of the `views_*`, `pattern_*` and `list_term` keys.

Behat tests keep their `@testmode` tags.

### Use case

Running a Behat test on a site with existing content can fail a test when nothing is broken, because the live content mixes with the test content.

For example, a page lists 3 featured articles. A test creates 3 articles and makes them featured. Existing featured articles still show in the list, so the test fails.

### How it works

1. Name every test content item with 1 pattern. For example, start every node title with `[TEST] `.
2. For each view that the tests check, make a filter of the view's entity type apply to it.
3. Tag the Behat test with `@testmode`. The tag puts the site in test mode, so only content that matches a filter stays in those views.

Behat Steps reads a table value that starts with `[` as plain text. Some other step libraries read a leading `[` as the start of a token. With those libraries, an unquoted `[TEST] Featured article` title fails to parse or creates content with the wrong title. Wrap the title in double quotes, as in this content step of the [Drupal Extension](https://github.com/jhedstrom/drupalextension):

```gherkin
Given the following "article" content:
  | title                     |
  | "[TEST] Featured article" |
```

The `@testmode` tag comes from the [Testmode steps](https://github.com/drevops/behat-steps/blob/main/docs/content/drupal-steps/testmode.md) of Behat Steps. Install them with `composer require --dev drevops/behat-steps:^4.3`.

To turn test mode on or off by hand, select **Enabled** or **Disabled** under **Test mode** on the settings page.

### Drush commands

Use the Drush commands to turn test mode on or off from a CI script or another test runner. They also turn test mode off after a crashed test run leaves it on.

```bash
drush testmode:enable     # Turn test mode on
drush testmode:disable    # Turn test mode off
drush testmode:status     # Show the mode, the settings and the filters
drush testmode:check      # List the problems of the enabled filters
```

`testmode:enable` and `testmode:disable` clear the cached views and the cached pages that carry the cache tags of an overridden config object. When test mode is already in the requested state, the command exits with code 0 and says so.

`testmode:status` prints a table with 1 line per filter. To print JSON with the settings of each filter, or only the mode, add a Drush output option:

```bash
drush testmode:status --format=json
drush testmode:status --field=mode
```

`testmode:check` exits with code 1 when an enabled filter has a problem, so a CI job can stop before the tests run. [Drift check](#drift-check) lists the problems it reports.

### Filter mechanics

Testmode filters only while test mode is on. A filter applies to a listing when all of these hold:

- The filter is enabled.
- Its entity type is the entity type that the listing lists.
- The view's machine name matches an include entry and no exclude entry, or the listing is the terms overview page and the filter has that option.

In a listing, an item stays when it matches all the conditions of at least 1 filter that applies. A listing that no filter applies to isn't filtered.

Each condition runs against the database tables of its entity type. A field in the main table, which is the data table of a translatable entity type and the base table otherwise, gets matched on that table. Any other field, such as a field added through **Manage fields** or a field of a referenced entity, gets matched in a subquery. Each translation is a separate row in a data table, so the conditions match each translation on its own.

A filter with errors, such as a condition on a field that no longer exists, matches no item. Testmode logs a warning to the `testmode` channel. Other filters on the same listing still apply. A listing whose only filter has errors shows no items, so a test fails instead of passing on real content.

#### Views that query the database

For a view that queries the database, Testmode adds 1 condition to the view's query: the item matches all the conditions of at least 1 filter. The view's own filters still apply, even when its filter groups use OR, so the condition only removes items. A filter applies only to a view whose base table is the main table of its entity type, so a Content filter never changes a user view.

#### Terms overview page

The core terms overview page of a vocabulary, at `/admin/structure/taxonomy/manage/{taxonomy_vocabulary}/overview`, doesn't use Views. Each enabled Taxonomy term filter with **Also filter the terms overview page** adds its conditions to the term query of that page.

#### Views on a Search API index

Search API has no `LIKE` operator, so it can't match patterns itself. Testmode filters these views in 2 steps:

1. It queries the database for the IDs of the items that match the filters. It keeps at most the number of IDs in **Maximum matching items for Search API views** per entity type, 100 by default, starting from the highest ID. Tests create their content last, so the highest IDs belong to the test content.
2. It adds 1 condition to the view's Search API query: the result must be 1 of those items.

Search API still runs the search, with the view's keywords, filters, facets, sorting and paging. For example, 20 nodes match `[TEST%`. The view's search returns 500 nodes, and 15 of them are among those 20. In test mode, the view shows those 15 nodes.

The conditions match database values, so the index needs no field for a matched field. A test item appears in the view only after Search API indexes it. When no item matches, the view shows no results. On an index that holds several entity types, the items of an entity type that no filter applies to stay in the results.

#### Cached views

Every view and every overridden config object carries the Testmode cache tags. The settings page, the Drush commands, the `Testmode` service and the `@testmode` tag of Behat Steps 4.3 or later invalidate these cache tags when they turn test mode on or off. Saving a filter or the Search API item limit clears only the cached views.

A page carries the tags of a config object only when the code that renders it adds the object as a cache dependency. If a cached page keeps an old config value, run `drush cache:rebuild`. Setting the `testmode.enabled` state with `drush state:set` leaves the caches as they are, so run `drush cache:rebuild` afterward.

#### Drift check

A filter names fields, bundles and views that other configuration owns, so a deploy can remove them without touching Testmode. The drift check reports these problems of each enabled filter:

| Problem | Severity |
|---|---|
| The entity type doesn't exist or can't be filtered | Error |
| The filter has no conditions, or a condition has no values or an unknown operator | Error |
| A field path doesn't resolve, such as a field that was deleted | Error |
| An operator doesn't fit its field | Error |
| A value doesn't fit its operator, such as text for **is less than** or 1 value for **is between** | Error |
| An **is** or **is not** value of a bundle field names no bundle | Warning |
| An include or exclude entry without `*` names no view of the entity type | Warning |
| The filter includes no view and no terms overview page | Warning |
| The terms overview option is on for a filter of another entity type | Warning |

An error makes the filter match no item. The settings page names the filters with problems at the top, and the **Status** column of the **Filters** table lists each problem. The status report shows a **Testmode filters** entry, and `drush testmode:check` exits with code 1.

### Extend Testmode

Implement these hooks in your own module to change how Testmode works:

| Hook | Use it to |
|---|---|
| `hook_testmode_mode_change()` | React when test mode turns on or off, such as to clear the cache of a custom listing |
| `hook_testmode_listing_filters_alter()` | Change which filters apply to a view or to the terms overview page |
| `hook_testmode_field_kind_alter()` | Set the operators of a field, such as **is newer than** on a custom timestamp field |
| `hook_testmode_filter_problems_alter()` | Add your own rules to the drift check, or hide a known problem |

Write each hook as a method with the `#[Hook]` attribute, in a class in your module's `src/Hook` directory:

```php
namespace Drupal\my_module\Hook;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Hook\Attribute\Hook;

class MyModuleTestmodeHooks {

  public function __construct(
    protected CacheTagsInvalidatorInterface $cacheTagsInvalidator,
  ) {
  }

  #[Hook('testmode_mode_change')]
  public function modeChange(bool $enabled): void {
    $this->cacheTagsInvalidator->invalidateTags(['my_module:listing']);
  }

}
```

`hook_testmode_mode_change()` doesn't run for the `@testmode` tag of Behat Steps, because the tag sets the `testmode.enabled` state without the `Testmode` service.

[`testmode.api.php`](testmode.api.php) documents the parameters of each hook, with an example. It also shows how to ship filters with your module and how to filter a listing that isn't a view.

## Additional requirements

None.

## Recommended modules

- [Behat Steps](https://github.com/drevops/behat-steps) - Its `@testmode` tag turns test mode on for a Behat scenario and off after it finishes.
- [Search API](https://www.drupal.org/project/search_api) - Testmode filters views on a Search API index to the items of the entities that match your filters.

## Similar projects

None.

## Supporting this project

- [GitHub Sponsors](https://github.com/sponsors/drevops) - Fund the development of Testmode and the other DrevOps projects.

## Community documentation

None.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards, running the tests and submitting a change. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

Testmode stores the view names, field names and condition values that an administrator enters in its filters. It passes each value to the database as a query argument. Its pages show these values, the labels of matching items and the config overrides from `settings.php` as escaped text. Testmode outputs no content from outside the site.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
