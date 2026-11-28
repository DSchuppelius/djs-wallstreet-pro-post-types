### Versionhistory

#### Version 1.3.0:

    1. Tools: reworked admin
       1. Tool details in the editor sidebar: kind as a switch, icon picker with preview,
          preview of the card
       2. List of tools: "Show in menu" as a switch per row, kind and menu flag in Quick Edit,
          filters for kind, area and "in menu only", columns for icon and address
       3. Toolbox > Settings replaces the section in the Customizer: catalog, overview, single
          tool, home page section, menu, addresses and the order of the areas
       4. Tools > Toolbox migration with tabs, status tiles, area suggestions, select all,
          a counter of the selection and a confirmation before converting
    2. Comments for tools: the content type supports comments; new setting "Open comments on all
       tools" (regardless of age and of the setting at the single tool); tools are never closed
       automatically by age
    3. Catalog: featured image of a tool, order of the areas adjustable per site
    4. New setting: show author and date below a tool (off by default)

#### Version 1.2.1:

    1. Tool catalog: the description of an area is part of the catalog (shown below the area
       in the overview); the index of every site is rebuilt on its next request
    2. New settings for the introduction of the toolbox and databox overview
    3. An overview without entries answers with 404 again instead of an empty page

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
