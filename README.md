<div align="center">
  <a href="" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Testmode logo"></a>
</div>

<h1 align="center">Drupal module to modify existing site content and configurations while running tests.</h1>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/testmode.svg)](https://github.com/drevops/testmode/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/testmode.svg)](https://github.com/drevops/testmode/pulls)
[![Test](https://github.com/drevops/testmode/actions/workflows/test.yml/badge.svg)](https://github.com/drevops/testmode/actions/workflows/test.yml)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/testmode)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-orange.svg)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11](https://img.shields.io/badge/Drupal-11-006AA9.svg)
![Drupal 12](https://img.shields.io/badge/Drupal-12-004B7A.svg)

</div>

---

Testmode filters the Drupal views you list while a test runs, so each of those views shows only the content that the test created. It's built for testing, so enable it on development and test sites only. Its code follows the Drupal coding standards and has test coverage.

## Use case

A Behat test on a site with existing content can fail because live content mixes with the test content. For example, a test creates 3 articles, marks them as featured and checks a list of 3 featured articles. The site's own featured articles also appear in that list, so the test fails although the feature works.

## Requirements

Testmode needs only Drupal core. It runs on Drupal 11.4 and later and on Drupal 12. To filter [Search API](https://www.drupal.org/project/search_api) views too, install Search API 1.25 or later and index the field each view filters on: the node title, term name or user mail.

## Installation

Install Testmode as a development dependency:

```shell
composer require --dev drupal/testmode
```

Then enable the `testmode` module.

## Post-installation

To set up Testmode, go to **Configuration > Development > Testmode** at `/admin/config/development/testmode`. The page needs the `administer site configuration` permission. On that page:

- Under **Lists**, enter the machine names of the views to filter, 1 per line, in the field for the view's entity type: **Node**, **Term** or **User**.
- To filter the core taxonomy term overview page too, select **Include Taxonomy Terms Overview**.
- Under **Patterns**, enter the MySQL `LIKE` patterns that test content matches, 1 per line, such as `[TEST%`. Node patterns go in **Node title**, term patterns in **Term name** and user patterns in **User mail**.
- To turn test mode on or off by hand, such as when you debug a test, select **Enabled** or **Disabled** under **Test mode**.

A new install lists the `content` view under **Node** and the `user_admin_people` view under **User**. Its patterns are `[TEST%` for node titles and term names and `%example%` for user emails.

## How it works

1. In your Behat tests, create content that matches the patterns, such as nodes with titles that start with `[TEST] `.
2. Under **Lists** on the Testmode settings page, add the machine name of each view that the tests check.
3. Tag each scenario that checks those views with `@testmode`. With the `TestmodeTrait` of [Behat Steps](https://github.com/drevops/behat-steps) in your context, the tag turns test mode on before the scenario and off after it. In test mode, each listed view shows only the items that match a pattern.

## Maintenance / Development

After the `Test` workflow passes, CI mirrors the `2.x` branch and each version tag to [drupal.org/project/testmode](http://drupal.org/project/testmode).

## Issues

Report bugs and request features in the [Testmode issue queue](https://www.drupal.org/project/issues/testmode).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards and running the tests. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
