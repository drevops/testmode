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

- **Filtered views** - Views you list show only content whose node title, term name, user email or entity label matches your patterns.
- **Any content entity type** - Media, comments, products and custom entities get their own views and patterns, matched on their label or on a field you name.
- **MySQL `LIKE` patterns** - Patterns such as `[TEST%` match the naming convention your tests already use.
- **Search API views** - Views on a Search API index show only the entities whose title, name, email or label matches your patterns.
- **Terms overview filtering** - The core taxonomy terms overview page, which doesn't use Views, gets filtered too.
- **Stray test mode warning** - Administrators see a warning on every page while test mode stays on.
- **Drush commands** - `testmode:enable`, `testmode:disable` and `testmode:status` turn test mode on and off and report its state from a terminal.

## Installation

```bash
composer require --dev drupal/testmode
drush pm:install testmode
```

## Post-installation

1. Go to **Configuration > Development > Testmode** at `/admin/config/development/testmode`. The page needs the `administer site configuration` permission.
2. Under **Lists**, enter the machine names of the views to filter in **Node**, **Term** and **User**, 1 per line.
3. Optional: Clear **Include Taxonomy Terms Overview** to leave the terms overview page unfiltered. It's selected by default.
4. Under **Patterns**, enter the MySQL `LIKE` patterns that test content matches in **Node title**, **Term name** and **User mail**, 1 per line, such as `[TEST%` for node titles.
5. Optional: Under **Other entity types**, fill in the views and patterns of each other entity type that your tests check. See [Filter views of other entity types](#filter-views-of-other-entity-types).
6. Click **Save configuration**.

The defaults filter the `content` view by node titles that match `[TEST%` and the `user_admin_people` view by user emails that match `%example%`.

### Filter views of other entity types

**Other entity types** lists every content entity type that Drupal stores in SQL tables, apart from nodes, terms and users. Each type has its own **Views**, **Patterns** and **Field**:

- **Views** - The machine names of the views to filter, 1 per line.
- **Patterns** - The MySQL `LIKE` patterns that test content matches, 1 per line.
- **Field** - The machine name of the field that the patterns match. Leave it empty to match the label field of the entity type, such as `name` for media.

The field has to be a base field that holds a single text value. It has to live in the entity type's data table, or in its base table when there's no data table. `name` qualifies on most entity types. Fields added through the **Manage fields** page live in tables of their own, so they can't be matched. An entity type without a label field, such as some custom entities, needs a field. **Save configuration** reports a field that the patterns can't match.

Set the same values in `settings.php` under the `entity_types` key, by entity type ID:

```php
$config['testmode.settings']['entity_types']['media'] = [
  'views' => ['media', 'media_library'],
  'patterns' => ['[TEST%'],
  'field' => '',
];
```

A view listed for an entity type that can't be filtered stays unfiltered, and Testmode logs a warning to the `testmode` channel. Nodes, terms and users keep their own fields under **Lists** and **Patterns**, so an `entity_types` entry for `node`, `taxonomy_term` or `user` has no effect. When 2 lists hold the same view, the first one applies, in this order: nodes, terms, users, then the other entity types.

### Use case

Running a Behat test on a site with existing content can produce false positives, because the live content mixes with the test content.

For example, a page lists 3 featured articles. A test creates 3 articles and makes them featured. Existing featured articles still show in the list, so the test fails.

### How it works

1. Name every test content item with 1 pattern. For example, start every node title with `[TEST] `.
2. Add the machine name of each view that the tests check to the Testmode settings.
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
drush testmode:status     # Show the mode, the views and the patterns
```

`testmode:enable` and `testmode:disable` clear the cached views, as the settings page does. When test mode is already in the requested state, the command exits with code 0 and says so.

`testmode:status` prints a table. To print JSON with the lists as arrays, or only the mode, add a Drush output option:

```bash
drush testmode:status --format=json
drush testmode:status --field=mode
```

### Filter mechanics

Testmode filters only while test mode is on, and only the listings that you name on the settings page. A listed view gets filtered only when the patterns field of its list holds at least 1 pattern. A view in more than 1 list takes the patterns of the first list in the order **Node**, **Term**, **User**.

Each list matches its patterns against 1 database column:

| List | Patterns field | Column the patterns match |
|---|---|---|
| **Node** | **Node title** | `title` in `node_field_data` |
| **Term** | **Term name** | `name` in `taxonomy_term_field_data` |
| **User** | **User mail** | `mail` in `users_field_data` |

Each translation is a separate row in these tables, so the patterns match each translation on its own.

#### Views that query the database

For a view that queries the database, Testmode adds 1 condition to the view's query: the column must match at least 1 of the patterns. The view's own filters still apply, even when its filter groups use OR, so the condition only removes items. A view that doesn't query the table of its list stays unfiltered, such as a user view in the **Node** list.

#### Terms overview page

The core terms overview page of a vocabulary, at `/admin/structure/taxonomy/manage/{taxonomy_vocabulary}/overview`, doesn't use Views. While **Include Taxonomy Terms Overview** is selected, Testmode adds the same condition to the term query of that page, with the patterns from **Term name**.

#### Views on a Search API index

Search API has no `LIKE` operator, so it can't match the patterns itself. Testmode filters these views in 2 steps:

1. It queries the database for the IDs of the items whose column matches the patterns. It keeps at most the number of IDs in **Maximum matching items for Search API views** under **Lists**, 100 by default, starting from the highest ID. Tests create their content last, so the highest IDs belong to the test content.
2. It adds 1 condition to the view's Search API query: the result must be 1 of those items.

Search API still runs the search, with the view's keywords, filters, facets, sorting and paging. For example, 20 nodes match `[TEST%`. The view's search returns 500 nodes, and 15 of them are among those 20. In test mode, the view shows those 15 nodes.

The patterns match database values, so the index needs no field for the title, name or email. A test item appears in the view only after Search API indexes it. When no item matches the patterns, the view shows no results.

A view on an index without the entity type of its list stays unfiltered, such as a view of a node index in the **User** list.

#### Cached views

Every view carries a Testmode cache tag. The settings page, the Drush commands and the `Testmode` service clear that tag when they turn test mode on or off. Saving the settings clears it too while test mode is on. Setting the `testmode.enabled` state directly, such as with `drush state:set`, doesn't clear it, so run `drush cache:rebuild` afterward.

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
