# Testmode 3.x filters

Working spec for the 3.x filter model. It's removed after the build lands.

## Model

A filter is a `testmode_filter` config entity: "in these listings, keep only the items of this entity type whose fields match these conditions." A site can have any number of filters, and several can target the same entity type.

```yaml
# testmode.filter.qa_pages.yml
id: qa_pages
label: 'QA pages'
status: true
entity_type: node
applies_to:
  include: ['*']                 # view machine names, * wildcards
  exclude: [content_moderation]  # exclude wins
  terms_overview: false          # taxonomy_term filters only
conditions:                      # AND between conditions
  - field: type
    operator: '='
    values: [page]               # OR between values
  - field: field_code
    operator: LIKE
    values: ['QA-%']
```

## Logic

```
item stays  ⇔  OR over applicable filters ( AND over conditions ( OR over values ) )
```

- A listing with no applicable filter isn't touched.
- A filter that can't be resolved (missing field, no conditions, a condition with no values) matches nothing, and a warning is logged. The other filters still apply.

## Where a filter applies

A filter applies to a listing when:

1. It's enabled.
2. The listing's base entity type is the filter's entity type:
   - SQL view: the view's base table is the entity type's data table, or its base table when it has no data table.
   - Search API view: the index holds the `entity:<type>` datasource.
3. The view ID matches an `include` entry and no `exclude` entry. `*` matches any characters.
4. The terms overview page counts for a `taxonomy_term` filter with `terms_overview: true`.

## Conditions

`field` is a path, in entity query syntax:

| Path | Meaning |
|---|---|
| `title` | The main property of a field |
| `body.summary` | A named property of a field |
| `uid.entity.mail` | A field of the entity that a reference field points to, 1 hop at most |

Fields can be base or configurable, single or multi-value. A multi-value field matches when any of its values matches.

| Operator | UI label | Values combine as |
|---|---|---|
| `LIKE` | matches | any matches |
| `NOT LIKE` | doesn't match | none matches |
| `=` | is | any equals |
| `!=` | is not | none equals |

A negative operator also passes an item with no value.

## SQL

- SQL views get the tag `testmode_filter`, with the applicable filter IDs in the query metadata. The query alter adds 1 OR group of filter AND groups on the base table alias.
- A field in the base table is matched on the base table alias directly.
- A field in a dedicated table, or behind a reference, is matched with a correlated `EXISTS` subquery. Translatable fields correlate on the langcode too.
- Negative operators on a dedicated or referenced field use `NOT EXISTS` with the positive condition.

## Search API

Matching item IDs come from the same conditions, run against the entity's data table. IDs are ordered by entity ID descending, capped by `search_api_max_items` per entity type, and added as `search_api_id IN (...)`. When an index has datasources without an applicable filter, their items stay: the condition is `datasource NOT IN (filtered datasources) OR search_api_id IN (...)`.

## Drift check

`FilterChecker` reports the problems of each enabled filter:

- The entity type is missing or can't be filtered.
- The filter has no conditions, or a condition has no values or an unknown operator.
- A field path doesn't resolve.
- An `=` or `!=` value of a bundle field names no bundle.
- An `include` or `exclude` entry without `*` names no view of the entity type.
- `terms_overview` is on for a filter of another entity type.

Problems show in:

- `drush testmode:check`, which exits 1 when there are any.
- The status report.
- A warning above the settings form that links to each filter with problems.
- The status column of the filter list.

## Shipped filters

| ID | Entity type | Applies to | Condition |
|---|---|---|---|
| `node_title` | node | `content` | `title LIKE [TEST%` |
| `taxonomy_term_name` | taxonomy_term | terms overview | `name LIKE [TEST%` |
| `user_mail` | user | `user_admin_people` | `mail LIKE %example%` |

## Upgrade from 2.x

A post-update writes the 2.x `views_*` lists into `include` and the `pattern_*` lists into the condition values of the 3 shipped filters, takes `terms_overview` from `list_term`, and removes the 2.x keys. A type with no 2.x patterns gets a disabled filter, because 2.x left its views unfiltered.

## UI

Settings page:

- A General section holds the test mode switch and the Search API item cap.
- A Filters table lists each filter with its label, entity type, applies-to summary, conditions summary and status or problems. Operations: Edit, Duplicate and Delete. An "Add filter" button sits above the table.

Filter form:

- Name with a machine name, an Enabled checkbox and an entity type select. The rest of the form loads over AJAX after an entity type is chosen. The entity type is fixed after the first save.
- Applies to:
  - Checkboxes for the views of the entity type, SQL and Search API.
  - A textarea for other views and wildcards.
  - An exclude textarea.
  - "Applies now to", which lists the views that the entries resolve to.
  - The terms overview checkbox, on taxonomy term filters only.
- Conditions: 1 row per condition with field, operator and values, plus Add condition and Remove over AJAX.
  - The field select groups the entity type's fields, then 1 group per reference field with the target type's fields.
  - Values use checkboxes for bundles, booleans and list fields, and a textarea (1 per line) otherwise.
- Preview matches: an AJAX button that shows how many items match the conditions, with up to 10 labels.
