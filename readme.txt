=== ZAA.CC Duplicate ===
Contributors: zaacc
Donate link: https://www.zaa.cc/en/product/donate/
Tags: duplicate, copy, clone, polylang, menu
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Duplicate pages, posts, custom post types and classic menus in one click. With Polylang, the copy keeps its language but none of the translations.

== Description ==

Built for multilingual sites running Polylang. Most duplication plugins copy every piece of metadata, including the Polylang translation group: the copy then takes over the original's translations, and the language switcher points to the wrong page. ZAA.CC Duplicate gives the copy the language of the original and leaves it out of every translation group, so the original keeps its translations.

It also duplicates block templates from the Site Editor, which WordPress does not do by itself, and classic menus (with their items, hierarchy and Polylang language switcher). It copies all metadata without a list of supported plugins to maintain, and opens the copy in the right editor (block or classic).

A "Duplicate" link appears:

* under each title in the lists (posts, pages, custom post types);
* in the bulk actions of these lists;
* in the "Summary" panel of the block editor and in the "Publish" box of the classic editor (the copy is made from the last saved version);
* under "Edit" in the admin bar, on the front end;
* in the actions menu (⋮) of a template, in the Site Editor (Appearance → Editor → Templates), with WordPress 7.2 or later.

Duplicate a block template: WordPress can duplicate template parts and patterns, but not templates. The copy is a published custom template named "Name (copy)". It gets a slug of its own, so it never replaces the original in the template hierarchy, and it can be assigned to a page or a post. A template that comes from the theme and was never edited can be duplicated too. The action is registered with the entity actions API of WordPress 7.2.

The copy takes the content, excerpt, parent, menu order, password, all taxonomies and all metadata (ACF, Yoast, featured image…), with no list of plugins to keep up to date. The author of the copy is the person who duplicates. Not copied: the history (old slugs, edit lock, trash data), Jetpack sharing flags and the editor choice remembered by Classic Editor.

Polylang: the copy gets the language of the original and stays out of any translation group; the original keeps its translations.

After duplicating, the copy opens in the classic editor if the Classic Editor plugin is active, otherwise in the block editor.

Settings (Settings → Duplicate):

* status of the copy: draft (default), pending review, private or published; someone who cannot publish gets a pending copy;
* after duplicating: open the copy (default) or stay on the list;
* title suffix, empty by default;
* content types. A type added later starts ticked. Media, templates, ACF definitions and WooCommerce types (which have their own duplication) are not offered.

Duplicate a menu (same page): classic menus from Appearance → Menus. The copy keeps the items, their hierarchy, their classes and the options added by other plugins (Polylang language switcher, etc.). It is assigned to no location. Default name: "Name (copy)", then "(copy 2)"…

Filters: zaa_duplicate_skip_post_types, zaa_duplicate_skip_taxonomies, zaa_duplicate_skip_meta, zaa_duplicate_classic_editor_active.
Actions: zaa_duplicate_post ( $new_id, $original ), zaa_duplicate_menu ( $new_id, $source, $map ).

== Installation ==

1. Install the plugin from Plugins → Add New, or upload the `zaa-cc-duplicate` folder to `wp-content/plugins/`.
2. Activate "ZAA.CC Duplicate".
3. If needed, adjust the status of the copy and the content types in Settings → Duplicate.

== Frequently Asked Questions ==

= Does the copy keep the Polylang translations? =

No. The copy gets the language of the original and belongs to no translation group, so the original keeps its translations and the language switcher still points to the right pages. You can then link the copy to its own translations in Polylang.

= Is the copy published right away? =

No. By default the copy is a draft. In Settings → Duplicate, you can choose pending review, private or published. Someone who cannot publish always gets a copy pending review.

= Which metadata is copied? =

All of it: ACF fields, Yoast SEO, featured image and the data of other plugins, with no list of plugins to keep up to date. Not copied: the history (old slugs, edit lock, trash data), Jetpack sharing flags and the editor choice remembered by Classic Editor. The zaa_duplicate_skip_meta filter leaves out other keys.

= Why is "Duplicate" missing from the actions menu of a template? =

This menu item needs WordPress 7.2 or later. The other "Duplicate" links work from WordPress 6.0.

= Can I duplicate WooCommerce products? =

WooCommerce has its own duplication for products, so its content types are not offered in the settings.

== Screenshots ==

1. The "Duplicate" link under each title in the lists of posts, pages and custom post types.
2. The "Duplicate" button in the sidebar of the block editor.
3. "Duplicate" in the actions menu of a template, in the Site Editor (WordPress 7.2 or later).
4. Settings: status of the copy, what happens after duplicating, title suffix.

== Changelog ==

= 1.3.4 =
* First release on WordPress.org.
