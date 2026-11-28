### Versionhistory

#### Version 1.2.0:

    1. New content type "Tool" for calculators and reference tables (Toolbox / Databox)
       1. Hierarchical taxonomy "Area", fields for kind (calculator/table), "Show in menu",
          icon and an optional external address; block editor enabled
       2. Addresses /toolbox/<name>/ and /datenbox/ (slugs adjustable in the Customizer, rewrite
          rules are refreshed automatically). Pages that still live below /toolbox/ keep working
          until they are migrated
       3. Catalog across all sites of a multisite network: every site publishes its own entries
          to a network option, the catalog only reads them (setting "Which tools does this site show?")
       4. Tools > Toolbox migration: turns the existing tool pages into tools in place (dry run,
          undo, area and kind suggested from the former menu), redirects for old addresses
       5. Structured data (WebApplication / Dataset) on single tools, tools added to Jetpack sitemaps
    2. Layout manager: sections "content" and "tools" can be enabled

#### Version 1.0.0:
    released
