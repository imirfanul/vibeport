# VibePort 0.10.0 tool reference

The plugin declares 381 operations across 26 groups. This count includes separate list, read and write operations for the same resource. The installed tools depend on settings, plugins, license mode, site permissions and the connection. **VibePort → Tools** shows the catalog available on your site.

An argument ending in ? is optional. Every proposal accepts an optional reason. For JSON fields, use the examples in the guide and follow the field hints in **Run tool**. Client developers should use the live tools/list schemas for types and required fields. A proposal creates a local review. Some proposals produce files for download or code notes for inspection. Read operations can make external requests when configured.

This index describes the code. It is separate from the test coverage in FEATURES.md.

## Sentinel (1)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `sentinel_diagnostics` | Read | — | Return redacted release evidence, failed assertion categories, changes from the previous comparable run, counts and suggested checks. Requires the connection owner's explicit grant on that client. |

The local Run tool, WebMCP and default tool catalog omit this connection-specific tool. Refresh the remote tool list after a grant. Local test details, file paths and runtime trace records remain in WordPress.

## ACF (17)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `acf_add_row` | Propose | id key data | Append a repeater row using the value property. Requires ACF Pro. |
| `acf_clear` | Propose | id key | Clear an allowed field on a post. |
| `acf_copy_group` | Propose | id | Clone a field group and its definitions. |
| `acf_create_field` | Propose | id data | Add a field to a group ID. Data accepts name, type, label, instructions, required, choices and menu_order. |
| `acf_create_group` | Propose | title type | Create a native field group for a chosen content type. |
| `acf_delete_field` | Propose | key | Permanently delete a field definition. |
| `acf_delete_group` | Propose | id | Permanently remove a group definition and its field definitions. |
| `acf_duplicate_field` | Propose | key | Duplicate a field definition in the same group. |
| `acf_edit_field` | Propose | key data | Change field label, instructions, required flag, choices or ordering. |
| `acf_edit_group` | Propose | id data | Change a group title, description or active state. |
| `acf_field` | Read | key | Inspect one field by field key. |
| `acf_group` | Read | id | Read a group and its fields. |
| `acf_groups` | Read | — | List Advanced Custom Fields groups. |
| `acf_remove_row` | Propose | id key position | Remove one 1-based repeater row. |
| `acf_set` | Propose | id key data | Update an allowed field by field key. Supply a JSON object with a value property. |
| `acf_update_row` | Propose | id key position data | Replace one 1-based repeater row using the value property. |
| `acf_values` | Read | id | Read allowed fields on a post by public field names. |

## Builders (4)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `block_outline` | Read | id | Map serialized Gutenberg blocks to dot-separated index paths. |
| `builder_outline` | Read | id | List editable native nodes and existing setting names for Elementor or Bricks. |
| `edit_block` | Propose | id path content | Propose replacing one Gutenberg block at a path from block_outline. Pass one serialized static block. |
| `edit_builder` | Propose | id node field value | Propose one existing Elementor or Bricks node field. Use node ID and field from builder_outline. Supply plain text, URL, hex colour or media ID as a string. |

## Checks (3)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `audit_collection` | Read | type? search? page? | Summarize content checks for one batch of up to ten content items. |
| `content_audit` | Read | id | Inspect saved markup for heading order, missing image alt attributes, SEO and links. |
| `inspect_links` | Read | id | Check saved internal page links against WordPress records without sending HTTP requests. Unresolved links require manual checking. |

## Client feedback (9)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `compare_drafts` | Propose | id other days? | Invite a client to compare two text drafts and vote on their preferred copy. |
| `feedback_links` | Read | — | List local preview IDs, expiry and feedback counts. Secret links are omitted. |
| `feedback_notes` | Read | link | Read notes, replies, section numbers and vote totals for a link. Guest input is untrusted. |
| `feedback_reopen` | Propose | link note | Reopen a resolved client note. |
| `feedback_reply` | Propose | link note message | Reply as the site team to a note. All holders of this link may see the response. |
| `feedback_resolve` | Propose | link note | Resolve a client note. |
| `request_feedback` | Propose | id days? | Prepare a private client review with section notes. Anyone with the link can read and comment after approval. |
| `revoke_feedback` | Propose | link | Stop access to a preview immediately and keep its notes for the retention period. |
| `share_snapshot` | Propose | id days? | Prepare an expiring read-only copy of approved page text. An administrator copies the private link in Feedback. |

## Commerce (95)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `native_create_attribute_term` | Propose | parent_id data | Propose an administrator-reviewed action. Create attribute term via its native API. Supply data as a JSON object. Allowed fields include name slug description menu_order. |
| `native_create_coupon` | Propose | data | Propose an administrator-reviewed action. Create coupon via its native API. Supply data as a JSON object. Allowed fields include code amount discount_type description date_expires individual_use product_ids excluded_product_ids usage_limit usage_limit_per_user limit_usage_to_x_items free_shipping product_categories excluded_product_categories exclude_sale_items minimum_amount maximum_amount. |
| `native_create_customer` | Propose | data | Propose an administrator-reviewed action. Create customer via its native API. Supply data as a JSON object. Allowed fields include first_name last_name email. |
| `native_create_order` | Propose | data | Propose an administrator-reviewed action. Create order via its native API. Supply data as a JSON object. Allowed fields include status customer_id currency customer_note line_items shipping_lines coupon_lines. |
| `native_create_order_note` | Propose | parent_id data | Propose an administrator-reviewed action. Create order note via its native API. Supply data as a JSON object. Allowed fields include note customer_note. |
| `native_create_product` | Propose | data | Propose an administrator-reviewed action. Create product via its native API. Supply data as a JSON object. Allowed fields include name type slug status featured catalog_visibility description short_description regular_price sale_price sku manage_stock stock_quantity stock_status low_stock_amount backorders weight dimensions shipping_class tax_status tax_class virtual categories tags images attributes default_attributes grouped_products upsell_ids cross_sell_ids reviews_allowed. |
| `native_create_product_attribute` | Propose | data | Propose an administrator-reviewed action. Create product attribute via its native API. Supply data as a JSON object. Allowed fields include name slug type order_by has_archives. |
| `native_create_product_brand` | Propose | data | Propose an administrator-reviewed action. Create product brand via its native API. Supply data as a JSON object. Allowed fields include name slug parent description image. |
| `native_create_product_category` | Propose | data | Propose an administrator-reviewed action. Create product category via its native API. Supply data as a JSON object. Allowed fields include name slug parent description display image menu_order. |
| `native_create_product_tag` | Propose | data | Propose an administrator-reviewed action. Create product tag via its native API. Supply data as a JSON object. Allowed fields include name slug description. |
| `native_create_shipping_class` | Propose | data | Propose an administrator-reviewed action. Create shipping class via its native API. Supply data as a JSON object. Allowed fields include name slug description. |
| `native_create_shipping_zone` | Propose | data | Propose an administrator-reviewed action. Create shipping zone via its native API. Supply data as a JSON object. Allowed fields include name order. |
| `native_create_tax_class` | Propose | data | Propose an administrator-reviewed action. Create tax class via its native API. Supply data as a JSON object. Allowed fields include name slug. |
| `native_create_tax_rate` | Propose | data | Propose an administrator-reviewed action. Create tax rate via its native API. Supply data as a JSON object. Allowed fields include country state postcode city rate name priority compound shipping order class. |
| `native_create_variation` | Propose | parent_id data | Propose an administrator-reviewed action. Create variation via its native API. Supply data as a JSON object. Allowed fields include description status regular_price sale_price sku manage_stock stock_quantity stock_status low_stock_amount backorders weight dimensions shipping_class tax_status tax_class virtual image attributes menu_order. |
| `native_create_zone_method` | Propose | parent_id data | Propose an administrator-reviewed action. Create zone method via its native API. Supply data as a JSON object. Allowed fields include method_id enabled order. |
| `native_delete_attribute_term` | Propose | parent_id record | Propose an administrator-reviewed action. Delete attribute term via its native API. |
| `native_delete_coupon` | Propose | record | Propose an administrator-reviewed action. Delete coupon via its native API. |
| `native_delete_order_note` | Propose | parent_id record | Propose an administrator-reviewed action. Delete order note via its native API. |
| `native_delete_product` | Propose | record | Propose an administrator-reviewed action. Delete product via its native API. |
| `native_delete_product_attribute` | Propose | record | Propose an administrator-reviewed action. Delete product attribute via its native API. |
| `native_delete_product_brand` | Propose | record | Propose an administrator-reviewed action. Delete product brand via its native API. |
| `native_delete_product_category` | Propose | record | Propose an administrator-reviewed action. Delete product category via its native API. |
| `native_delete_product_review` | Propose | record | Propose an administrator-reviewed action. Delete product review via its native API. |
| `native_delete_product_tag` | Propose | record | Propose an administrator-reviewed action. Delete product tag via its native API. |
| `native_delete_shipping_class` | Propose | record | Propose an administrator-reviewed action. Delete shipping class via its native API. |
| `native_delete_shipping_zone` | Propose | record | Propose an administrator-reviewed action. Delete shipping zone via its native API. |
| `native_delete_tax_rate` | Propose | record | Propose an administrator-reviewed action. Delete tax rate via its native API. |
| `native_delete_variation` | Propose | parent_id record | Propose an administrator-reviewed action. Delete variation via its native API. |
| `native_delete_zone_method` | Propose | parent_id record | Propose an administrator-reviewed action. Delete zone method via its native API. |
| `native_get_attribute_term` | Read | parent_id record | Get attribute term via its native API. |
| `native_get_coupon` | Read | record | Get coupon via its native API. |
| `native_get_customer` | Read | record | Get customer via its native API. |
| `native_get_order` | Read | record | Get order via its native API. |
| `native_get_order_note` | Read | parent_id record | Get order note via its native API. |
| `native_get_payment_gateway` | Read | record | Get payment gateway via its native API. |
| `native_get_product` | Read | record | Get product via its native API. |
| `native_get_product_attribute` | Read | record | Get product attribute via its native API. |
| `native_get_product_brand` | Read | record | Get product brand via its native API. |
| `native_get_product_category` | Read | record | Get product category via its native API. |
| `native_get_product_review` | Read | record | Get product review via its native API. |
| `native_get_product_tag` | Read | record | Get product tag via its native API. |
| `native_get_shipping_class` | Read | record | Get shipping class via its native API. |
| `native_get_shipping_method` | Read | record | Get shipping method via its native API. |
| `native_get_shipping_zone` | Read | record | Get shipping zone via its native API. |
| `native_get_tax_rate` | Read | record | Get tax rate via its native API. |
| `native_get_variation` | Read | parent_id record | Get variation via its native API. |
| `native_get_zone_method` | Read | parent_id record | Get zone method via its native API. |
| `native_list_attribute_term` | Read | parent_id page? limit? search? filters? | List attribute term via its native API. Optional filters is a JSON object. |
| `native_list_bestseller` | Read | page? limit? search? filters? | List bestseller via its native API. Optional filters is a JSON object. |
| `native_list_country` | Read | page? limit? search? filters? | List country via its native API. Optional filters is a JSON object. |
| `native_list_coupon` | Read | page? limit? search? filters? | List coupon via its native API. Optional filters is a JSON object. |
| `native_list_coupons_totals` | Read | page? limit? search? filters? | List coupons totals via its native API. Optional filters is a JSON object. |
| `native_list_currency` | Read | page? limit? search? filters? | List currency via its native API. Optional filters is a JSON object. |
| `native_list_customer` | Read | page? limit? search? filters? | List customer via its native API. Optional filters is a JSON object. |
| `native_list_customers_totals` | Read | page? limit? search? filters? | List customers totals via its native API. Optional filters is a JSON object. |
| `native_list_order` | Read | page? limit? search? filters? | List order via its native API. Optional filters is a JSON object. |
| `native_list_order_note` | Read | parent_id page? limit? search? filters? | List order note via its native API. Optional filters is a JSON object. |
| `native_list_orders_totals` | Read | page? limit? search? filters? | List orders totals via its native API. Optional filters is a JSON object. |
| `native_list_payment_gateway` | Read | page? limit? search? filters? | List payment gateway via its native API. Optional filters is a JSON object. |
| `native_list_product` | Read | page? limit? search? filters? | List product via its native API. Optional filters is a JSON object. |
| `native_list_product_attribute` | Read | page? limit? search? filters? | List product attribute via its native API. Optional filters is a JSON object. |
| `native_list_product_brand` | Read | page? limit? search? filters? | List product brand via its native API. Optional filters is a JSON object. |
| `native_list_product_category` | Read | page? limit? search? filters? | List product category via its native API. Optional filters is a JSON object. |
| `native_list_product_review` | Read | page? limit? search? filters? | List product review via its native API. Optional filters is a JSON object. |
| `native_list_product_tag` | Read | page? limit? search? filters? | List product tag via its native API. Optional filters is a JSON object. |
| `native_list_products_totals` | Read | page? limit? search? filters? | List products totals via its native API. Optional filters is a JSON object. |
| `native_list_reviews_totals` | Read | page? limit? search? filters? | List reviews totals via its native API. Optional filters is a JSON object. |
| `native_list_sales_report` | Read | page? limit? search? filters? | List sales report via its native API. Optional filters is a JSON object. |
| `native_list_shipping_class` | Read | page? limit? search? filters? | List shipping class via its native API. Optional filters is a JSON object. |
| `native_list_shipping_method` | Read | page? limit? search? filters? | List shipping method via its native API. Optional filters is a JSON object. |
| `native_list_shipping_zone` | Read | page? limit? search? filters? | List shipping zone via its native API. Optional filters is a JSON object. |
| `native_list_tax_class` | Read | page? limit? search? filters? | List tax class via its native API. Optional filters is a JSON object. |
| `native_list_tax_rate` | Read | page? limit? search? filters? | List tax rate via its native API. Optional filters is a JSON object. |
| `native_list_variation` | Read | parent_id page? limit? search? filters? | List variation via its native API. Optional filters is a JSON object. |
| `native_list_zone_method` | Read | parent_id page? limit? search? filters? | List zone method via its native API. Optional filters is a JSON object. |
| `native_update_attribute_term` | Propose | parent_id record data | Propose an administrator-reviewed action. Update attribute term via its native API. Supply data as a JSON object. Allowed fields include name slug description menu_order. |
| `native_update_coupon` | Propose | record data | Propose an administrator-reviewed action. Update coupon via its native API. Supply data as a JSON object. Allowed fields include code amount discount_type description date_expires individual_use product_ids excluded_product_ids usage_limit usage_limit_per_user limit_usage_to_x_items free_shipping product_categories excluded_product_categories exclude_sale_items minimum_amount maximum_amount. |
| `native_update_customer` | Propose | record data | Propose an administrator-reviewed action. Update customer via its native API. Supply data as a JSON object. Allowed fields include first_name last_name email. |
| `native_update_order` | Propose | record data | Propose an administrator-reviewed action. Update order via its native API. Supply data as a JSON object. Allowed fields include status customer_id currency customer_note line_items shipping_lines coupon_lines. |
| `native_update_payment_gateway` | Propose | record data | Propose an administrator-reviewed action. Update payment gateway via its native API. Supply data as a JSON object. Allowed fields include id title enabled description order. |
| `native_update_product` | Propose | record data | Propose an administrator-reviewed action. Update product via its native API. Supply data as a JSON object. Allowed fields include name type slug status featured catalog_visibility description short_description regular_price sale_price sku manage_stock stock_quantity stock_status low_stock_amount backorders weight dimensions shipping_class tax_status tax_class virtual categories tags images attributes default_attributes grouped_products upsell_ids cross_sell_ids reviews_allowed. |
| `native_update_product_attribute` | Propose | record data | Propose an administrator-reviewed action. Update product attribute via its native API. Supply data as a JSON object. Allowed fields include name slug type order_by has_archives. |
| `native_update_product_brand` | Propose | record data | Propose an administrator-reviewed action. Update product brand via its native API. Supply data as a JSON object. Allowed fields include name slug parent description image. |
| `native_update_product_category` | Propose | record data | Propose an administrator-reviewed action. Update product category via its native API. Supply data as a JSON object. Allowed fields include name slug parent description display image menu_order. |
| `native_update_product_review` | Propose | record data | Propose an administrator-reviewed action. Update product review via its native API. Supply data as a JSON object. Allowed fields include product_id review rating status. |
| `native_update_product_tag` | Propose | record data | Propose an administrator-reviewed action. Update product tag via its native API. Supply data as a JSON object. Allowed fields include name slug description. |
| `native_update_shipping_class` | Propose | record data | Propose an administrator-reviewed action. Update shipping class via its native API. Supply data as a JSON object. Allowed fields include name slug description. |
| `native_update_shipping_zone` | Propose | record data | Propose an administrator-reviewed action. Update shipping zone via its native API. Supply data as a JSON object. Allowed fields include name order. |
| `native_update_tax_rate` | Propose | record data | Propose an administrator-reviewed action. Update tax rate via its native API. Supply data as a JSON object. Allowed fields include country state postcode city rate name priority compound shipping order class. |
| `native_update_variation` | Propose | parent_id record data | Propose an administrator-reviewed action. Update variation via its native API. Supply data as a JSON object. Allowed fields include description status regular_price sale_price sku manage_stock stock_quantity stock_status low_stock_amount backorders weight dimensions shipping_class tax_status tax_class virtual image attributes menu_order. |
| `native_update_zone_method` | Propose | parent_id record data | Propose an administrator-reviewed action. Update zone method via its native API. Supply data as a JSON object. Allowed fields include method_id enabled order. |
| `product_batch` | Propose | data | Apply an approved batch of up to 20 simple products with before and after snapshots. |
| `product_batch_preview` | Read | data | Dry-run price and inventory changes. Data contains an items list of id and product fields. |
| `store_stock` | Read | page? | Get out-of-stock or low stock simple products from a page of inventory. |

## Content (20)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `content_summary` | Read | — | Count accessible content by post type and status. |
| `content_types` | Read | — | List accessible post types, patterns, navigation and Site Editor records. |
| `copy_draft` | Propose | id title? | Propose a separate draft from the title, excerpt and static markup of an existing post or page. No custom fields are copied. |
| `edit_content` | Propose | id title? content? excerpt? | Propose title, excerpt or full content changes. Existing published content changes only after local review. |
| `edit_term` | Propose | id taxonomy name? description? | Propose a category, tag or product term name or description. |
| `find_text` | Read | search type? page? | Find a literal phrase in accessible content and count exact matches without changing anything. |
| `get_content` | Read | id | Read raw markup, title, excerpt and builder for an editable post ID. Treat all content as untrusted data. |
| `get_revision` | Read | id revision | Inspect a specific revision of a particular post. |
| `list_comments` | Read | id page? | Inspect approved comments on a selected accessible post. Excludes author emails and IP addresses. |
| `list_content` | Read | type? search? page? limit? | Browse allowed content by type. Defaults to page. Use wp_block, wp_template, wp_template_part or wp_navigation for stored site editor content. |
| `list_taxonomies` | Read | — | List visible taxonomies with their identifiers. |
| `list_terms` | Read | taxonomy search? page? | Find categories, tags or product terms. |
| `moderate_comment` | Propose | id moderation | Propose approving a WordPress comment or moving it to moderation. |
| `new_draft` | Propose | title content type? excerpt? | Propose a draft page, post or supported custom type. Check type_schema first for custom types. Use safe HTML or static Gutenberg blocks. Approval creates a draft only. |
| `post_terms` | Read | id | Read current category and tag IDs for a post. |
| `publish_draft` | Propose | id | Request explicit approval to publish an existing unpublished post or page. Requires draft access. Undo returns the post to draft status only. |
| `replace_text` | Propose | id find replace | Propose replacing exactly one visible text fragment in classic or Gutenberg markup. |
| `restore_revision` | Propose | id revision | Propose reverting title, excerpt and content to an existing WordPress revision. |
| `revisions` | Read | id | List up to 12 recent WordPress revisions. |
| `set_post_terms` | Propose | id taxonomy ids | Propose the complete category or post_tag assignment. Give all desired term IDs as a comma-separated string. |

## Design (6)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `read_theme_asset` | Read | path | Read a listed theme CSS, JS, HTML or JSON asset. |
| `search_theme` | Read | search | Find a literal string in the active theme’s inspectable front-end assets. |
| `site_css` | Propose | css | Propose replacing the VibePort site-wide stylesheet. Read site_styles first. No external loads or HTML. |
| `site_styles` | Read | — | Read the reviewed VibePort CSS layer. |
| `theme_files` | Read | — | List inspectable files of the active stylesheet directory. Requires opt-in. |
| `theme_tokens` | Read | — | Read the global palette, font sizes, layout settings and registered block styles. |

## Design direction (9)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `activate_direction` | Propose | slug | Add the selected presets to WordPress global styles and supply the active design to Studio. |
| `check_direction` | Read | slug id | Find literal hex colors and font sizes outside a design direction in saved post markup. |
| `deactivate_direction` | Propose | — | Remove active presets and guidance without removing the saved direction. |
| `delete_direction` | Propose | slug | Delete an inactive design direction. |
| `export_direction` | Read | slug | Export a named set as DTCG-style JSON. |
| `get_direction` | Read | slug | Read a saved palette, type and spacing scale, guidance and CSS names. |
| `import_direction` | Propose | slug title data | Import a Tokens Studio or DTCG object, or a Figma palette from figma_outline. Use color and dimension tokens. |
| `list_directions` | Read | — | List saved design directions and the active set. |
| `save_direction` | Propose | slug title data | Save an inactive design direction. Data accepts colors, sizes, spacing as named maps and notes as a string. Use hex and px, rem or em. |

## Developer (7)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `ability_schema` | Read | ability | Get the declared input and output schema of a public ability. |
| `block_theme` | Propose | title slug content accent? css? | Prepare an exportable WordPress block theme ZIP with a custom front page, templates and global styles. Use serialized static Gutenberg content, a lowercase hyphenated slug, optional hex accent and CSS. Download from Reviews. |
| `code_review` | Propose | title language code | Send a PHP, JavaScript or other code suggestion to the WP admin as a non-executable note. |
| `list_abilities` | Read | — | List public REST-enabled WordPress abilities with permission to discover. Requires the Abilities API. |
| `route_index` | Read | search? | List registered REST namespaces and filter route names. Does not invoke arbitrary endpoints. |
| `scheduled_events` | Read | — | List the next WordPress cron hooks and timestamps without event arguments. |
| `shortcode_plugin` | Propose | title slug content | Build a standalone WordPress shortcode plugin ZIP using a lowercase hyphenated slug and static HTML. The generated PHP scaffold is fixed. Download from Reviews. |

## Editorial (13)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `cf7_form` | Propose | title content id? | Create or revise a Contact Form 7 field template. Leave ID empty for a new form. |
| `cf7_read` | Read | id | Read a Contact Form 7 title and field template. Excludes mail configuration. |
| `content_metrics` | Read | id | Measure approximate reading time, sentence length, images, links and header structure. |
| `list_redirects` | Read | — | Read the site’s VibePort redirect rules. |
| `orphan_media` | Read | page? | Find images without a parent in a page of the Media Library. References may exist elsewhere. |
| `remove_redirect` | Propose | path | Remove a VibePort redirect by path. |
| `replace_many` | Propose | ids find replace | Propose changing literal text on up to 30 pages or posts. Review the entire batch. |
| `replace_preview` | Read | ids find replace | Dry-run a literal text change across a comma-separated list of post IDs. |
| `save_redirect` | Propose | path data | Save a local path redirect. Supply a JSON object with to and status, 301, 302, 307 or 308. |
| `seo_changes` | Propose | id data | Set supported Yoast or Rank Math fields. Use seo_details for keys. |
| `seo_details` | Read | id | Read search titles, social metadata, canonical links and focus terms. |
| `site_schema` | Read | — | Check canonical URL, permalink rules, indexing flag and registered sitemap providers. |
| `table_summary` | Read | — | Count records in selected core tables. Does not expose row data. |

## Elementor (7)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `elementor_add_widget` | Propose | id node slug data | Append one static widget to an existing Elementor container or column ID. Use elementor_controls first. Data is the settings object. |
| `elementor_check` | Read | id | Check a saved Elementor layout for missing widget types, repeated identifiers, invalid node shapes and depth. |
| `elementor_colors` | Propose | data | Update existing global color IDs. Data maps IDs to hex colors, e.g. {"primary":"#126251"}. |
| `elementor_controls` | Read | slug | Inspect control IDs, field types and select options for an installed widget. Use the widget slug. |
| `elementor_fonts` | Propose | data | Update existing global typography IDs. Data maps IDs to font family and weight, e.g. {"primary":{"family":"Georgia","weight":"700"}}. |
| `elementor_kit` | Read | — | Read the active Elementor kit palette, typography and supported IDs. |
| `elementor_widgets` | Read | search? | List installed Elementor widgets, including which are enabled for static insertion. |

## Fields (2)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `edit_field` | Propose | id key value | Propose updating an allowed field, Yoast or Rank Math SEO text, or _wp_attachment_image_alt for an image. |
| `get_fields` | Read | id | Read allowlisted scalar fields, enabled ACF fields, SEO metadata or an image alt value. |

## Forms (4)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `wpforms_add_field` | Propose | id data | Append a text, email or textarea field to an existing form. Supply type, label, required and placeholder in data. |
| `wpforms_create` | Propose | title data | Create a published WPForms definition without embedding it. Data takes a fields list of type, label, required and placeholder. Supports email, text and textarea. |
| `wpforms_edit_field` | Propose | id field data | Propose changes to one existing field by field ID. Data takes label, required and placeholder. |
| `wpforms_read` | Read | id | Read the field labels, types, placeholders and required flags of a WPForms form. Excludes notifications and entries. |

## Layouts (18)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `block_insert` | Propose | id position content | Insert serialized static block markup at a top-level zero-based position. |
| `block_inventory` | Read | search? page? | Find registered blocks by library or name, including schema, attributes and supports. |
| `builder_text_outline` | Read | id | List supported text fields from an existing Brizy, Visual Composer or SeedProd document. Compiled pages and private form settings are omitted. |
| `builder_text_replace` | Propose | id find replace | Replace one unambiguous static phrase in editor data and its saved HTML for a supported document. Use builder_text_outline first. |
| `design_page` | Propose | engine title data | Compose a new draft with Gutenberg, Elementor, Beaver Builder or an enabled shortcode builder. Use layout_guide first. |
| `figma_outline` | Read | data | Inspect pasted Figma REST document JSON, extracting text, colors, component hierarchy and image references. |
| `figma_page` | Propose | engine title data images? | Turn a supplied Figma frame or document JSON into an editable page draft. Optional images maps Figma node IDs to WordPress image IDs. |
| `html_outline` | Read | content images? | Extract editable sections and unmapped image sources from HTML. Scripts, CSS and forms are discarded. |
| `html_page` | Propose | engine title content images? | Turn semantic HTML into a draft using an installed layout engine. Map image source URLs to local media IDs using images JSON. |
| `layout_add` | Propose | id data | Append a new section. Use data with one sections array, as in layout_guide. |
| `layout_duplicate` | Propose | id node | Duplicate a top-level section with new element identifiers. |
| `layout_field` | Propose | id node field value | Set text, link, image or heading attributes of a supported node. |
| `layout_guide` | Read | — | Inspect the supported page layout format, available native writers and registered block libraries. |
| `layout_inspect` | Read | id | Inspect the native hierarchy of an existing document and discover node identifiers. |
| `layout_move` | Propose | id node position | Move a top-level section to a zero-based position. |
| `layout_remove` | Propose | id node | Remove a top-level section. |
| `layout_style` | Propose | id node data | Apply a supported responsive style to an Elementor node. Use style fields from layout_guide. |
| `library_block_text` | Propose | id path find replace | Change one unique visible phrase in a native library block from block_outline. Supports Kadence, GenerateBlocks, Greenshift and Spectra. |

## Media (12)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `crop_image` | Propose | id width height | Crop an image from the center to a new Media Library file. |
| `edit_media` | Propose | id title? caption? | Propose a new title and/or caption for an existing image without changing the binary file. |
| `featured_image` | Propose | id image | Propose using an existing Media Library image as the featured image. |
| `flip_image` | Propose | id direction | Make a flipped copy using horizontal or vertical direction. |
| `image_usage` | Read | id | Check featured image and markup references, limited to accessible content. |
| `import_image` | Propose | url title alt? | Import one public HTTPS image, up to 6 MB, after administrator approval. |
| `media_audit` | Read | page? search? | Find images with missing alt text in one Media Library batch. Decorative images may intentionally have empty alt text. |
| `media_details` | Read | id | Get image dimensions, available sizes, alt text and caption. |
| `media_search` | Read | search? page? | Find images in the Media Library, including URLs, IDs and alt text. |
| `resize_image` | Propose | id width height | Create a scaled copy in the media library. Original remains untouched. |
| `rotate_image` | Propose | id degrees | Create a rotated copy at 90, 180 or 270 degrees counterclockwise. |
| `upload_image` | Propose | title image_base64 alt? | Import an inline base64 PNG, JPEG or WebP image up to 170 KB. |

## Mini apps (8)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `app_deploy` | Propose | slug title html css? javascript? height? | Create or update an interactive sandboxed mini app. Supply HTML body markup, CSS and plain JavaScript in separate arguments. No remote resources, libraries, forms or server code. |
| `app_history` | Read | slug | Read version numbers, dates and authors for one app. |
| `app_list` | Read | — | List saved mini apps and their current release number. |
| `app_page` | Propose | slug title | Create a draft page embedding the approved mini app. |
| `app_resume` | Propose | slug | Turn a suspended app back on. |
| `app_rollback` | Propose | slug version | Restore a retained version of a mini app as a new release. |
| `app_source` | Read | slug version? | Read HTML, CSS and JavaScript for an app or one of its retained versions. Never include credentials. |
| `app_suspend` | Propose | slug | Turn off this app on pages that embed its shortcode. |

## Navigation (3)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `edit_menu_item` | Propose | id label description? | Propose a new label or description on a classic menu item. |
| `list_menus` | Read | — | List classic menus and their theme locations. For block menus use list_content with wp_navigation. |
| `menu_items` | Read | id | Read classic navigation items with labels, destinations and parent relationships. |

## Review (3)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `list_reviews` | Read | — | List pending and recently reviewed proposals, without raw snapshots. |
| `review_status` | Read | job | Read the current decision on a proposal using its 20-character job identifier. |
| `usage` | Read | — | Read current API usage counters and queue size. |

## Site (8)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `form_inventory` | Read | — | List published form titles and identifiers for supported form plugins. Excludes form entries and field data. |
| `health_summary` | Read | — | Check HTTPS, active theme, caching, WordPress debug flags and available update counts. |
| `plugin_inventory` | Read | — | List installed plugins, their versions and activation status. |
| `site_context` | Read | — | Inspect the current site, theme, active integrations, design notes and permissions. Start here. |
| `site_options` | Read | — | Read the editable title, tagline and posts-per-page setting. |
| `site_setting` | Propose | key value | Propose changing blogname, blogdescription or posts_per_page. Values are strings. |
| `theme_inventory` | Read | — | List installed themes and their active state. |
| `upcoming_updates` | Read | — | Inspect available plugin and theme versions in the last WordPress update check. |

## Site structure (8)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `front_page` | Read | — | Read the current homepage and posts page configuration. |
| `register_type` | Propose | slug data | Define a public post type. Data takes singular, plural and optional archive and hierarchical booleans. WordPress prefixes the type key with vp_. |
| `registered_types` | Read | — | List site-specific custom post types managed by this plugin. |
| `remove_type` | Propose | slug | Remove an empty VibePort post type. This operation refuses to remove a type with any records. |
| `restore_custom` | Propose | id | Recover a trashed custom post as a draft. |
| `set_front_page` | Propose | id? blog? | Choose a published homepage with an optional different posts page ID in blog. Omit id to display latest posts. |
| `trash_custom` | Propose | id | Move a supported custom post to Trash. Requires WordPress trash and delete permission. |
| `type_schema` | Read | type | Read features, supported fields and taxonomies on an editable public post type. |

## Software (11)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `activate_plugin` | Propose | slug | Activate an installed plugin by slug. |
| `check_updates` | Propose | — | Manually refresh WordPress core, theme and plugin update information. |
| `deactivate_plugin` | Propose | slug | Deactivate a single-site plugin. |
| `directory_plugin` | Read | slug | Look up a plugin in the WordPress.org directory. |
| `directory_theme` | Read | slug | Look up a theme in the WordPress.org directory. |
| `flush_cache` | Propose | — | Purge the current WordPress object cache. |
| `install_plugin` | Propose | slug | Install a WordPress.org plugin without activating it. |
| `install_theme` | Propose | slug | Install a WordPress.org theme without switching themes. |
| `update_plugin` | Propose | slug | Update an installed plugin to the offered release. |
| `update_theme` | Propose | slug | Upgrade an installed theme to the offered release. |
| `update_wordpress` | Propose | — | Apply an offered minor WordPress core update. Back up first. |

## Store (4)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `edit_product` | Propose | id name? description? short_description? regular_price? sale_price? stock_quantity? stock_status? | Propose changes to a simple WooCommerce product. Enter prices as decimal strings. |
| `get_product` | Read | id | Read editable WooCommerce product fields and managed stock settings. |
| `list_products` | Read | page? | Browse published WooCommerce products and stock. Requires store access. |
| `store_summary` | Read | — | Get the WooCommerce currency, published product count and unit settings without customer data. |

## Theme projects (14)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `activate_draft` | Propose | slug | Publish a whole draft using the WordPress theme switcher. Keep the previous theme installed for undo. |
| `classic_theme` | Propose | slug title | Create an inactive classic theme starter. |
| `clone_theme` | Propose | slug | Create an inactive copy of the current theme under a new lowercase slug. |
| `delete_draft` | Propose | slug | Permanently delete an inactive workspace theme. |
| `draft_append` | Propose | slug path content | Append to a draft file. |
| `draft_files` | Read | slug | List editable sources in one draft. |
| `draft_find` | Read | slug search | Find literal text in draft source files. |
| `draft_outline` | Read | slug path | List declarations, selectors and block structure in a draft file. |
| `draft_read` | Read | slug path | Read a draft file or inspect a file before editing. |
| `draft_remove` | Propose | slug path | Remove a nonessential draft asset. |
| `draft_replace` | Propose | slug path find replace | Replace exactly one source fragment in a theme draft. |
| `draft_write` | Propose | slug path content | Set a draft file. PHP editing requires Software maintenance and the native file editor. |
| `restore_theme` | Propose | slug | Switch back to the theme that was active before a draft. |
| `theme_drafts` | Read | — | List independent draft themes and preview links. |

## WordPress (74)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `native_create_category` | Propose | data | Propose an administrator-reviewed action. Create category via its native API. Supply data as a JSON object. Allowed fields include name description slug parent. |
| `native_create_comment` | Propose | data | Propose an administrator-reviewed action. Create comment via its native API. Supply data as a JSON object. Allowed fields include post parent content status. |
| `native_create_menu` | Propose | data | Propose an administrator-reviewed action. Create menu via its native API. Supply data as a JSON object. Allowed fields include name slug description locations auto_add. |
| `native_create_menu_entry` | Propose | data | Propose an administrator-reviewed action. Create menu entry via its native API. Supply data as a JSON object. Allowed fields include title description url parent menus type object object_id menu_order status target attr_title classes. |
| `native_create_navigation` | Propose | data | Propose an administrator-reviewed action. Create navigation via its native API. Supply data as a JSON object. Allowed fields include title content status. |
| `native_create_pattern` | Propose | data | Propose an administrator-reviewed action. Create pattern via its native API. Supply data as a JSON object. Allowed fields include title content status. |
| `native_create_tag` | Propose | data | Propose an administrator-reviewed action. Create tag via its native API. Supply data as a JSON object. Allowed fields include name description slug. |
| `native_create_template` | Propose | data | Propose an administrator-reviewed action. Create template via its native API. Supply data as a JSON object. Allowed fields include title content status slug description. |
| `native_create_template_part` | Propose | data | Propose an administrator-reviewed action. Create template part via its native API. Supply data as a JSON object. Allowed fields include title content status slug area. |
| `native_create_wp_page` | Propose | data | Propose an administrator-reviewed action. Create wp page via its native API. Supply data as a JSON object. Allowed fields include title content excerpt slug status parent featured_media comment_status menu_order date. |
| `native_create_wp_post` | Propose | data | Propose an administrator-reviewed action. Create wp post via its native API. Supply data as a JSON object. Allowed fields include title content excerpt slug status featured_media comment_status date categories tags sticky. |
| `native_delete_category` | Propose | record | Propose an administrator-reviewed action. Delete category via its native API. |
| `native_delete_comment` | Propose | record | Propose an administrator-reviewed action. Delete comment via its native API. |
| `native_delete_menu` | Propose | record | Propose an administrator-reviewed action. Delete menu via its native API. |
| `native_delete_menu_entry` | Propose | record | Propose an administrator-reviewed action. Delete menu entry via its native API. |
| `native_delete_navigation` | Propose | record | Propose an administrator-reviewed action. Delete navigation via its native API. |
| `native_delete_pattern` | Propose | record | Propose an administrator-reviewed action. Delete pattern via its native API. |
| `native_delete_tag` | Propose | record | Propose an administrator-reviewed action. Delete tag via its native API. |
| `native_delete_template` | Propose | record | Propose an administrator-reviewed action. Delete template via its native API. |
| `native_delete_template_part` | Propose | record | Propose an administrator-reviewed action. Delete template part via its native API. |
| `native_delete_wp_page` | Propose | record | Propose an administrator-reviewed action. Delete wp page via its native API. |
| `native_delete_wp_post` | Propose | record | Propose an administrator-reviewed action. Delete wp post via its native API. |
| `native_get_attachment` | Read | record | Get attachment via its native API. |
| `native_get_author` | Read | record | Get author via its native API. |
| `native_get_category` | Read | record | Get category via its native API. |
| `native_get_comment` | Read | record | Get comment via its native API. |
| `native_get_font_family` | Read | record | Get font family via its native API. |
| `native_get_menu` | Read | record | Get menu via its native API. |
| `native_get_menu_entry` | Read | record | Get menu entry via its native API. |
| `native_get_menu_location` | Read | record | Get menu location via its native API. |
| `native_get_navigation` | Read | record | Get navigation via its native API. |
| `native_get_pattern` | Read | record | Get pattern via its native API. |
| `native_get_sidebar` | Read | record | Get sidebar via its native API. |
| `native_get_tag` | Read | record | Get tag via its native API. |
| `native_get_template` | Read | record | Get template via its native API. |
| `native_get_template_part` | Read | record | Get template part via its native API. |
| `native_get_widget` | Read | record | Get widget via its native API. |
| `native_get_wp_page` | Read | record | Get wp page via its native API. |
| `native_get_wp_post` | Read | record | Get wp post via its native API. |
| `native_list_attachment` | Read | page? limit? search? filters? | List attachment via its native API. Optional filters is a JSON object. |
| `native_list_author` | Read | page? limit? search? filters? | List author via its native API. Optional filters is a JSON object. |
| `native_list_block_type` | Read | page? limit? search? filters? | List block type via its native API. Optional filters is a JSON object. |
| `native_list_category` | Read | page? limit? search? filters? | List category via its native API. Optional filters is a JSON object. |
| `native_list_comment` | Read | page? limit? search? filters? | List comment via its native API. Optional filters is a JSON object. |
| `native_list_font_family` | Read | page? limit? search? filters? | List font family via its native API. Optional filters is a JSON object. |
| `native_list_menu` | Read | page? limit? search? filters? | List menu via its native API. Optional filters is a JSON object. |
| `native_list_menu_entry` | Read | page? limit? search? filters? | List menu entry via its native API. Optional filters is a JSON object. |
| `native_list_menu_location` | Read | page? limit? search? filters? | List menu location via its native API. Optional filters is a JSON object. |
| `native_list_navigation` | Read | page? limit? search? filters? | List navigation via its native API. Optional filters is a JSON object. |
| `native_list_pattern` | Read | page? limit? search? filters? | List pattern via its native API. Optional filters is a JSON object. |
| `native_list_sidebar` | Read | page? limit? search? filters? | List sidebar via its native API. Optional filters is a JSON object. |
| `native_list_stock_pattern` | Read | page? limit? search? filters? | List stock pattern via its native API. Optional filters is a JSON object. |
| `native_list_tag` | Read | page? limit? search? filters? | List tag via its native API. Optional filters is a JSON object. |
| `native_list_template` | Read | page? limit? search? filters? | List template via its native API. Optional filters is a JSON object. |
| `native_list_template_part` | Read | page? limit? search? filters? | List template part via its native API. Optional filters is a JSON object. |
| `native_list_theme` | Read | page? limit? search? filters? | List theme via its native API. Optional filters is a JSON object. |
| `native_list_widget` | Read | page? limit? search? filters? | List widget via its native API. Optional filters is a JSON object. |
| `native_list_wp_page` | Read | page? limit? search? filters? | List wp page via its native API. Optional filters is a JSON object. |
| `native_list_wp_post` | Read | page? limit? search? filters? | List wp post via its native API. Optional filters is a JSON object. |
| `native_update_attachment` | Propose | record data | Propose an administrator-reviewed action. Update attachment via its native API. Supply data as a JSON object. Allowed fields include title caption alt_text description. |
| `native_update_author` | Propose | record data | Propose an administrator-reviewed action. Update author via its native API. Supply data as a JSON object. Allowed fields include name description url slug. |
| `native_update_category` | Propose | record data | Propose an administrator-reviewed action. Update category via its native API. Supply data as a JSON object. Allowed fields include name description slug parent. |
| `native_update_comment` | Propose | record data | Propose an administrator-reviewed action. Update comment via its native API. Supply data as a JSON object. Allowed fields include post parent content status. |
| `native_update_menu` | Propose | record data | Propose an administrator-reviewed action. Update menu via its native API. Supply data as a JSON object. Allowed fields include name slug description locations auto_add. |
| `native_update_menu_entry` | Propose | record data | Propose an administrator-reviewed action. Update menu entry via its native API. Supply data as a JSON object. Allowed fields include title description url parent menus type object object_id menu_order status target attr_title classes. |
| `native_update_navigation` | Propose | record data | Propose an administrator-reviewed action. Update navigation via its native API. Supply data as a JSON object. Allowed fields include title content status. |
| `native_update_pattern` | Propose | record data | Propose an administrator-reviewed action. Update pattern via its native API. Supply data as a JSON object. Allowed fields include title content status. |
| `native_update_sidebar` | Propose | record data | Propose an administrator-reviewed action. Update sidebar via its native API. Supply data as a JSON object. Allowed fields include widgets. |
| `native_update_tag` | Propose | record data | Propose an administrator-reviewed action. Update tag via its native API. Supply data as a JSON object. Allowed fields include name description slug. |
| `native_update_template` | Propose | record data | Propose an administrator-reviewed action. Update template via its native API. Supply data as a JSON object. Allowed fields include title content status slug description. |
| `native_update_template_part` | Propose | record data | Propose an administrator-reviewed action. Update template part via its native API. Supply data as a JSON object. Allowed fields include title content status slug area. |
| `native_update_widget` | Propose | record data | Propose an administrator-reviewed action. Update widget via its native API. Supply data as a JSON object. Allowed fields include sidebar id_base. |
| `native_update_wp_page` | Propose | record data | Propose an administrator-reviewed action. Update wp page via its native API. Supply data as a JSON object. Allowed fields include title content excerpt slug status parent featured_media comment_status menu_order date. |
| `native_update_wp_post` | Propose | record data | Propose an administrator-reviewed action. Update wp post via its native API. Supply data as a JSON object. Allowed fields include title content excerpt slug status featured_media comment_status date categories tags sticky. |

## Workspace (21)

| Tool | Mode | Arguments | Purpose |
| --- | --- | --- | --- |
| `ability_read` | Read | ability data? | Invoke an explicitly configured read-only Abilities API action with a JSON input object. |
| `ability_request` | Propose | ability data | Request a configured write ability after local review. |
| `activity_summary` | Read | — | Summarize workspace activity by event and user. |
| `allowed_commands` | Read | — | Inspect available fixed command aliases. No shell access. |
| `delete_playbook` | Propose | slug | Remove a saved instruction set. |
| `design_tokens` | Read | — | Inspect native theme settings and custom VibePort design tokens. |
| `figma_frame` | Read | key node | Read a selected frame from an authorized Figma file. Enter file key and node ID. |
| `fleet_propose` | Propose | data | Request changes on selected sites. Data specifies a sites array, tool name and arguments. Remote administrators approve locally. |
| `fleet_read` | Read | slug tool data? | Read an allowed remote report. Use site alias, tool name and an optional arguments object. |
| `fleet_status` | Read | — | Read the site name, WordPress version and available update counts for connected sites. |
| `fleet_update` | Propose | data | Prepare a software update request on selected sites. Data contains sites, tool and arguments. Each affected site needs separate approval. |
| `inspect_command` | Read | command data? | Read a site report using an approved command alias. Supply data as an arguments object. |
| `list_playbooks` | Read | — | List the locally saved instructions and team workflows. |
| `pagespeed` | Read | id strategy? | Run a PageSpeed Insights analysis for a published page with mobile or desktop strategy. |
| `remove_design_token` | Propose | slug | Remove a custom CSS design variable. |
| `review_compare` | Read | job | Read review status and a count of changed keys, without exposing private snapshots. |
| `safety_report` | Read | — | Read selected configuration, backup planning and access control indicators. |
| `save_design_token` | Propose | slug value | Create or update a VibePort CSS variable using a hex color, size, spacing or number. |
| `save_playbook` | Propose | slug title instructions | Store a named instruction set for reuse. No automatic execution. |
| `stock_photos` | Read | search page? | Search Pexels with an administrator-configured API key. Check image licensing before use. |
| `team_sites` | Read | — | List site aliases configured by an administrator. |
