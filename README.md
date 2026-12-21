<div align="center">
  <a href="" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Testmode logo"></a>
</div>

<h1 align="center">Testmode</h1>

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

**Testmode** stops existing site content from breaking tests that run against a site with real data. In test mode, the views you pick show only the nodes, terms, users and other content entities that match your test content patterns. Existing content that matches a pattern stays visible, so use patterns that only test content matches. Testmode supports testing, so install it on development and test sites only.

## Features

- **A filter per entity type** - Nodes, terms, users, media, comments, products and custom entities each get a filter with their own views, patterns, fields and options.
- **Filtered views** - Views a filter lists show only the entities whose label, or a field you choose, matches the patterns.
- **Pickers and wildcards** - Pick views and fields from lists, or enter names and wildcards such as `media_*`.
- **MySQL `LIKE` patterns** - Patterns such as `[TEST%` match the naming convention your tests already use.
- **Search API views** - Views on a Search API index show only the entities whose label or chosen fields match the patterns.
- **Terms overview filtering** - The core taxonomy terms overview page, which doesn't use Views, gets filtered too.
- **Stray test mode warning** - Administrators see a warning on every page while test mode stays on.
- **Drush commands** - `testmode:enable`, `testmode:disable` and `testmode:status` turn test mode on and off and report its state from a terminal.

## Installation

```bash
composer require --dev drupal/testmode
drush pm:install testmode
```

## Post-installation

Testmode filters views through filters. Each filter belongs to 1 content entity type and lists the views of that type to filter, the patterns that test content matches and the fields that the patterns match. Content, Taxonomy term and User get a filter on install.

The settings page needs the `administer site configuration` permission. To add a filter for another entity type:

1. Go to **Configuration > Development > Testmode** at `/admin/config/development/testmode`.
2. Click **Add filter**, then the entity type, such as **Media (media)**. The list shows only the entity types without a filter.
3. Under **Views**, select the views to filter. The list shows the views of the entity type, including views on a Search API index that holds it.
4. Optional: In **Other views or wildcards**, enter more view machine names, 1 per line. `*` matches any characters, so `media_*` matches every view whose name starts with `media_`. A view that doesn't exist yet, such as one that a test module installs, goes here too.
5. In **Patterns**, enter the MySQL `LIKE` patterns that test content matches, 1 per line, such as `[TEST%`.
6. Optional: Under **Fields**, select the fields that the patterns match, or enter field names or wildcards in **Other fields or wildcards**. An item matches when any of these fields matches any pattern. Leave both empty to match the label field, such as `name` for media.
7. Click **Save**.

To change or remove a filter, click **Edit** or **Delete** in its row of the **Filters** table. Some entity types have options of their own on the filter page. Under **Taxonomy term options**, clear **Include the terms overview page** to leave the terms overview page unfiltered.

The defaults filter the `content` view by node titles that match `[TEST%` and the `user_admin_people` view by user emails that match `%example%`. Term names that match `[TEST%` are filtered on the terms overview page.

The patterns can match a base field that holds 1 text value in the table of the entity data. That's the data table of a translatable entity type, otherwise the base table. Fields added through the **Manage fields** page live in tables of their own, so they can't be matched. An entity type without a label field, such as some custom entities, needs a field. **Save** reports a field or wildcard that the patterns can't match.

The **General** section of the settings page holds the settings that apply to every filter: **Test mode** and **Maximum matching items for Search API views**.

### Configure filters in settings.php

Each filter is a configuration item named `testmode.filter.<entity type ID>`. Override its values in `settings.php`:

```php
$config['testmode.filter.node']['patterns'] = ['[TEST%', '[QA%'];
$config['testmode.filter.user']['fields'] = ['mail', 'name'];
$config['testmode.filter.taxonomy_term']['settings']['overview'] = FALSE;
$config['testmode.settings']['search_api_max_items'] = 50;
```

An override changes a filter that exists. To filter another entity type, add its filter on the settings page first.

### Upgrade from 2.x

Run `drush updatedb` after you update to 3.x. The update moves the `views_node`, `views_term`, `views_user`, `pattern_node`, `pattern_term` and `pattern_user` settings into the Content, Taxonomy term and User filters, and **Include Taxonomy Terms Overview** into the option of the Taxonomy term filter. The User filter gets the `mail` field, so user patterns keep matching email addresses.

Then update the code and settings that used the 2.x names:

- Replace `$config['testmode.settings']['views_node']` and the other 2.x keys in `settings.php` with the filter keys that [Configure filters in settings.php](#configure-filters-in-settingsphp) shows. Drupal ignores an override of a key that doesn't exist, so a stale override leaves its views unfiltered.
- Replace `getNodeViews()`, `setNodeViews()` and the other per-type methods of the `Testmode` service with the filter of the entity type, as in `Testmode::getInstance()->getOrCreateFilter('node')->setViews(['content'])->save()`.
- Replace `invalidateCahes()` with `invalidateCaches()`, and `getListTerm()`, `setListTerm()` and `setTermsList()` with the `overview` setting of the Taxonomy term filter.
- Read `filters` in the JSON output of `drush testmode:status`, in place of the `views_*`, `pattern_*` and `list_term` keys.

The `@testmode` tag of Behat Steps works with 3.x as it is.

### Use case

Running a Behat test on a site with existing content can produce false positives, because the live content mixes with the test content.

For example, a page lists 3 featured articles. A test creates 3 articles and makes them featured. Existing featured articles still show in the list, so the test fails.

### How it works

1. Name every test content item with 1 pattern. For example, start every node title with `[TEST] `.
2. Add each view that the tests check to the filter of its entity type.
3. Tag the Behat test with `@testmode`. The tag puts the site in test mode, which filters out every item in those views that doesn't match the pattern. Only content that matches the pattern stays in the view.

Behat Steps reads a table value that starts with `[` as plain text. Some other step libraries read a leading `[` as the start of a token. With those libraries, an unquoted `[TEST] Featured article` title fails to parse or creates content with the wrong title. Wrap the title in double quotes, as in this content step of the [Drupal Extension](https://github.com/jhedstrom/drupalextension):

```gherkin
Given the following "article" content:
  | title                     |
  | "[TEST] Featured article" |
```

The `@testmode` tag comes from the [Testmode steps](https://github.com/drevops/behat-steps/blob/main/docs/content/drupal-steps/testmode.md) of Behat Steps. Install them with `composer require --dev drevops/behat-steps:^4`.

To turn test mode on or off by hand, select **Enabled** or **Disabled** under **Test mode** on the settings page.

### Drush commands

Use the Drush commands to turn test mode on or off from a CI script or another test runner. They also turn test mode off after a crashed test run leaves it on.

```bash
drush testmode:enable     # Turn test mode on
drush testmode:disable    # Turn test mode off
drush testmode:status     # Show the mode, the settings and the filters
```

`testmode:enable` and `testmode:disable` clear the cached views, as the settings page does. When test mode is already in the requested state, the command exits with code 0 and says so.

`testmode:status` prints a table with 1 line per filter. To print JSON with the filters as they're stored, or only the mode, add a Drush output option:

```bash
drush testmode:status --format=json
drush testmode:status --field=mode
```

### Filter mechanics

Testmode filters only while test mode is on, and only the listings that a filter names. A listed view gets filtered only when its filter holds at least 1 pattern. A view that more than 1 filter lists takes the patterns of the filter whose entity type ID comes first alphabetically.

Each filter matches its patterns against the columns of its fields in the table of the entity data. The default filters match these columns:

| Filter | Fields | Column the patterns match |
|---|---|---|
| **Content (node)** | Label | `title` in `node_field_data` |
| **Taxonomy term (taxonomy_term)** | Label | `name` in `taxonomy_term_field_data` |
| **User (user)** | `mail` | `mail` in `users_field_data` |

Each translation is a separate row in a data table, so the patterns match each translation on its own. A view listed for an entity type that can't be filtered, such as one whose field doesn't exist, stays unfiltered. Testmode logs a warning to the `testmode` channel.

#### Views that query the database

For a view that queries the database, Testmode adds 1 condition to the view's query: at least 1 of the columns must match at least 1 of the patterns. The view's own filters still apply, even when its filter groups use OR, so the condition only removes items. A view that doesn't query the table of its entity type stays unfiltered, such as a user view that the Content filter lists.

#### Terms overview page

The core terms overview page of a vocabulary, at `/admin/structure/taxonomy/manage/{taxonomy_vocabulary}/overview`, doesn't use Views. The Taxonomy term filter has the **Include the terms overview page** option. While it's selected, Testmode adds the same condition to the term query of that page, with the patterns of that filter.

#### Views on a Search API index

Search API has no `LIKE` operator, so it can't match the patterns itself. Testmode filters these views in 2 steps:

1. It queries the database for the IDs of the items whose columns match the patterns. It keeps at most the number of IDs in **Maximum matching items for Search API views**, 100 by default, starting from the highest ID. Tests create their content last, so the highest IDs belong to the test content.
2. It adds 1 condition to the view's Search API query: the result must be 1 of those items.

Search API still runs the search, with the view's keywords, filters, facets, sorting and paging. For example, 20 nodes match `[TEST%`. The view's search returns 500 nodes, and 15 of them are among those 20. In test mode, the view shows those 15 nodes.

The patterns match database values, so the index needs no field for the matched column. A test item appears in the view only after Search API indexes it. When no item matches the patterns, the view shows no results.

A view on an index without its entity type stays unfiltered, such as a view of a node index that the User filter lists.

#### Cached views

Every view carries the Testmode cache tags. The settings page, the Drush commands and the `Testmode` service clear them when they turn test mode on or off. Saving a filter or the general settings clears them too. Setting the `testmode.enabled` state directly, such as with `drush state:set`, doesn't clear it, so run `drush cache:rebuild` afterward.

## Additional requirements

None.

## Recommended modules

- [Behat Steps](https://github.com/drevops/behat-steps) - Its `@testmode` tag turns test mode on for a Behat scenario and off after it finishes.
- [Search API](https://www.drupal.org/project/search_api) - Testmode filters views on a Search API index to the items of the entities that match the patterns.

## Similar projects

None.

## Supporting this project

- [GitHub Sponsors](https://github.com/sponsors/drevops) - Fund the development of Testmode and the other DrevOps projects.

## Community documentation

None.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards and running the tests. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

Testmode stores the view names, patterns and field names that an administrator enters on its settings page. It passes each pattern to the database as a query argument of a `LIKE` condition, and it outputs no content from outside the site.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
