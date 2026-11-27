=== Printess Editor ===
Contributors: printess
Tags: personalization, customizer, configurator, web2print, photo books
Requires at least: 5.9
Tested up to: 7.1
WC Tested up to: 11.2.2
Stable tag: 2.0.0-beta.1
Requires PHP: 8.1
License: MIT
License URI: https://opensource.org/licenses/MIT

Personalize anything! Friendship mugs, t-shirts, greeting cards. Limitless possibilities.

== Description ==

The Printess Editor makes creating personalized templates fast and easy.
It comes with its own layout editor and the frontend for your customers to customize the various options.
Sell photo mugs, t-shirts, photo books or other personalized content within minutes.

Shoppers personalize a product right on the product page. Their design travels with the cart line
through checkout to the order, and paid orders are sent to Printess for production automatically.

Head over to https://printess.com , register your account for free and start selling.

= Two engines in one plugin =

From version 2.0 the plugin carries two engines, and exactly one of them runs in your shop:

* **Version 1** is the integration shops have used until now. It is kept unchanged, so a shop that
  updates keeps working exactly as before.
* **Version 2** is a complete rewrite with better theme support, more settings and pickers that
  read your Printess account. It needs WordPress 6.5 and WooCommerce 9.0 or newer.

Shops that already used version 1 stay on version 1 after the update. A fresh installation that
meets version 2's requirements starts on version 2. You choose the engine under
**Printess → Engine**. That screen lists what a switch changes for your shop and compares your
version 1 and version 2 settings, so you can take them over before you switch. Switching back is
possible at any time.

= Version 2 highlights =

* Personalize on the product page, with the design shown in the cart, mini-cart, checkout, order
  and order emails.
* Classic themes, block themes and page builders are all supported, including the WooCommerce
  Cart, Checkout and Mini-Cart blocks. The design reaches the cart through the theme's own form,
  the Store API or a direct request, and a theme compatibility report shows which your shop uses.
* Customers can edit a design from the cart, save designs to their account and continue them later,
  and reorder personalized lines from past orders. An optional reminder asks them to save.
* Back-office pickers read your real Printess account: templates, editor themes and languages,
  print settings, photobook themes, impositions, dropshipping product definitions, layout snippets
  and template form fields.
* Variants: WooCommerce attributes and template form fields stay in sync both ways, with a
  separate template or merge templates per variation and the page count of photo books per variant.
* Pricing: surcharges from form fields, prices per item, circulation (prints per table row) and the
  record count of a data table as the quantity.
* Preset form fields from the customer's account, their addresses and Advanced Custom Fields,
  including images imported from URLs.
* Production on payment or after approval, with status checks, print file downloads and the
  merchant's own editor for an ordered design. Order data (order number, line, quantity, SKU,
  addresses) is written into template form fields at the time of production.
* Dropshipping, including producing a line again.
* Tracking events in the browser for analytics.
* High Performance Order Storage (HPOS), WPML and Polylang compatible.

== External services ==

This plugin is an interface to the Printess service, a cloud-based web-to-print and personalization
platform operated by Printess GmbH & Co. KG, Gutzmannstraße 26, 15755 Teupitz, Germany. A Printess
account is required to use this plugin. Both engines use the same service in the same way.

The personalization editor itself is not contained in this plugin. It is loaded from Printess
servers when a customer opens a personalizable product, and design rendering, image processing and
the generation of print-ready production files take place on Printess servers.

= Domains contacted =

* editor.printess.com - loaded in the customer's browser when the editor is opened, and delivers the
  editor application itself (JavaScript, CSS, fonts and template resources). The domain can be
  changed in the Printess settings.
* api.printess.com - the Printess API. It is used to store and manage saved designs and to send
  placed orders to production. Version 2 also uses it to read your Printess account from the
  WordPress admin, so that the settings screens can offer your real templates, print settings,
  themes, dropshipping products and snippets instead of free-text fields. The domain can be changed
  in the Printess settings.

Printess also hosts the design preview thumbnails that are displayed in the cart, in the customer's
saved designs and in the order views. These images are loaded by the browser directly from the URL
that Printess returns for each design.

Printess sends production and shipping status callbacks back to your shop, at REST endpoints that
this plugin registers under /wp-json/printess/v1/ and /wp-json/printess/v2/. Your shop URL is passed
to Printess when a production job is started.

In version 2 the browser never contacts the Printess API for back-office data. The settings screens
call this plugin's own REST endpoints, which forward the request from your server, so your Printess
service token stays on the server and is never rendered into a page.

= When the plugin connects =

* No connection to Printess is made when the plugin is installed or activated.
* Nothing is sent to Printess before you have entered your Printess tokens.
* In the WordPress admin, Printess is contacted when you open a Printess settings screen or the
  Printess tab of a product, and when you test the connection.
* On the storefront, the editor is loaded only for products that have a Printess template assigned,
  and only into the customer's browser. Shop pages without Printess products do not contact Printess.
* When an order is placed or approved, the ordered designs are sent to Printess for production.
* Certificates are always verified. There is no debug setting that turns this off.

= Data sent to Printess =

* For the settings screens: your Printess service token and the query for whatever is being listed,
  for example a template name when the form fields of that template are read. This concerns your own
  Printess account; no shop, order or customer data is sent with these requests.
* When a customer opens the editor: your Printess shop token, the name of the template to
  personalize, the editor appearance settings (theme, language and thumbnail size) and any preset
  form field values you configured, which can include the customer's name and address.
* While personalizing: the design itself, including all texts and the images the customer uploads,
  is stored at Printess by the editor and identified by a save token. Your shop stores that save
  token and a thumbnail URL with the cart line and the order.
* When a design is saved to a customer account: the save token, the design name and a thumbnail URL,
  together with an identifier for the customer.
* When an order is produced: the save token, the number of copies, the print and output settings,
  your shop URL and a callback URL of your shop, together with order data that is written into
  template form fields for production - order id, line item id, quantity, SKU, product name, and the
  billing and shipping address of the order.
* For dropshipping orders: the delivery address is additionally stored at Printess so that the
  dropship partner can ship the item. This includes the customer's e-mail address, the selected
  shipping method and the customer's order note.

Printess Terms of Service: https://www.printess.com/legal/Printess_AGB_EN.html
Printess Privacy Policy: https://www.printess.com/legal/PrivacyPolicy_EN.html

As the shop operator, you are responsible for informing your customers in your own privacy policy
that their data is processed by Printess.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/` and activate it. WooCommerce must be active.
2. Go to **Printess** in the admin menu and enter your service token and shop token from your
   Printess account (https://account.printess.com).
3. Check **Printess → Engine** to see which engine your shop runs, and switch if you want to.
4. Open a product, go to its Printess settings and assign a template.

Check https://www.printess.com/plugins/WoocommerceInstall.html for a step-by-step guide to your
first product.

== Frequently Asked Questions ==

= How to get started? =

Check https://www.printess.com/plugins/WoocommerceInstall.html for the installation process and your first product.

= Which engine does my shop run? =

**Printess → Engine** shows it. A shop that had Printess tokens or Printess products before the
update runs version 1; a fresh installation runs version 2 if WordPress and WooCommerce are new
enough, and version 1 otherwise.

= Does updating change my shop? =

No. A shop on version 1 keeps running version 1, with all its settings, products, saved designs and
orders, until you switch on the Engine screen.

= What happens to my orders and saved designs when I switch? =

They are kept. Orders that are already in production keep reporting back whichever engine runs, and
saved designs and personalized order lines from version 1 are shown and handled by version 2.

= Can I switch back to version 1? =

Yes, on the same screen, at any time. Version 2 never changes version 1's settings unless you copy
them over yourself. If the admin itself no longer loads, add
`define( 'PRINTESS_ENGINE', 'legacy' );` to `wp-config.php`.

= I installed the Printess Editor V2 beta. Do I still need it? =

No. This plugin contains version 2. While both are installed, only this plugin runs, and the beta
can be deactivated and deleted.

= Where to get support? =

Check our manual at https://printess.com/kb/user-manual/ or
write an e-mail to support@printess.com , we'll answer asap :).

= How much does it cost? =

The account is free of charge.
Only pay when your customers order something.
10 orders are free.

Please check https://printess.com/pricing.html for more details.

= Which open source components are used? =

The Printess editor loaded from Printess servers uses third-party open source components. Their
licences are listed at https://www.printess.com/kb.html#more/open-source.html

== Screenshots ==


== Copyright ==

Printess Editor, Copyright (c) 2026 Printess GmbH & Co. KG
Printess Editor is distributed under the terms of the MIT License.

The Printess editor and the Printess service are proprietary software provided by Printess GmbH &
Co. KG under the Printess Terms of Service linked above. They are not part of this plugin.

== Changelog ==

= 1.0 =
* Initial release

= 1.1.0 =
* Added: Possibility to use different templates for variations.
* Fixed: Deletion of variants when a Printess template is assigned.

= 1.4.6 =
* Added: Replaced table of personalized items in customer order detail view with CSS-Grid for easier styling.
* Fixed: Adding personalized items to basket failed for variants in case the item was added through the personalized items table inside the customers order detail view.

= 1.4.7 =
* Added: possibility to change saved design name on second and every consecutive "save" click.

= 1.4.8 =
* Fixed: Fixed broken printess settings after entering wrong api domain which resulted in a disappearing save button

= 1.4.9 =
* Fixed: broken saving of designs that created a new saved design with the same name on every second save click.
* Fixed: better table structure for saved designs in saved designs view and personalized products in order detail view
* Added: Option "Show original product in basket" that when unchecked does not display the original product inside the basket after editing a basket item.
* Added: Personalized items are now put upfront inside the shopping cart whereas the last edited one is on top.

= 1.5.0 =
* Added: Support for HPOS
* Added: Translation of "this item was edited. Consider removing it from your cart"
* Last version to support PHP 7.0 . New versions will need at least PHP 8.1 See php versions that still have security support: https://www.php.net/supported-versions.php

= 1.5.1 =
* Added: Moved personalized items table in order detail view on top of order detials
* Added: Better styling for saved designs table.

= 1.5.2 =
* Fixed: When using Ajax to add items to the cart, the editor did not close when adding items to the cart.

= 1.5.3 =
* Fixed: Broken Editor Overlay behavior in case the shop system is specifiying a maximum width for body and is moving the body into the browser center.

= 1.5.4 =
* Fixed: Fixed broken variant handling when editing cart item from within mini (overlay) cart. The Design variant (production pdf after the order) stayed the same, but the basket item and then later the ordered variant used the first available product variant.

= 1.5.5 =
* Fixed: Fixed issues with printess_adjust_add_to_cart being called with only 2 paramters instead of 3 due to customers theme handling things differently.

= 1.6.0 =
* Added: Reimplemented Printess Editor integration for better theme handling. The new implementation is only depending on one single woo commerce render callback now which leads to better theme support.
* Added: Order time values like orderId, lineItemId, itemQuantity etc. are know written to form fields at the time of production. List of new fields (A form field with the given name must exist):
  itemQuantity
  itemSku
  orderId
  orderName
  lineItemId
  productCategories
  productCategorySlugs
  productTags
  productTagSlugs

  ShippingFirstName
  ShippingLastName
  ShippingName
  ShippingAddress1
  ShippingAddress2
  ShippingCity
  ShippingCompany
  ShippingCountry
  ShippingCountryCode
  ShippingPhone
  ShippingProvince
  ShippingProvinceCode
  ShippingZip

  BillingFirstName
  BillingLastName
  BillingName
  BillingAddress1
  BillingAddress2
  BillingCity
  BillingCompany
  BillingCountry
  BillingCountryCode
  BillingPhone
  BillingProvince
  BillingProvinceCode
  BillingZip

= 1.6.1 =
* Fixed: Fixed some stylings in the last version that caused some issues with some themes.

= 1.6.2 =
* The text "Saving your design" on your product page is now hidden from the beggining so that it is eeven not visible on slow loading pages.

= 1.6.3 =
* Fixed: Fixed the broken (ignored) template configuration on variant level.

= 1.6.4 =
* Fixed: Removed -webkit-fill-available from body css that prevented scrolling on some themes

= 1.6.5 =
* Fixed: All css changes to body and html tags are now only applied during the time the printess editor is open due to problems with some themes.

= 1.6.6 =
* Fixed: Fixed Design Now button position to be next to the quantity selector in case of product variants.

= 1.6.7 =
* Fixed: Fixed Invisible Save dialog when clicking on the save button inside the designer
* Fixed: Fixed missing production time form fields

= 1.6.9 =
* Fixed: Removed printess_DropshipNonce from admin order view
* Fixed: Hitting enter inside the product form should not be adding the item into the basket without opening the printerss designer for personalisation any more.
* Added: Admin Order View now always displays the order item id; There is a new option inside the printess settings to also display line item id on customer order view of personalized items.

= 1.6.10 =
* Added: Added support for page redirect after "add to cart event" even in case ajax is enabled for add to cart action.

= 1.6.11 =
* Fixed: Fixed issues with single products where not added to the cart anymore.

= 1.6.12 =
* Fixed: Removed URL modifications that canceled the submit while trying to add an item to the cart.

= 1.6.13 =
* Fixed: Fixed broken page redirects after adding item to cart for saved designs and edited cart items
* Added: Basic support for page redirects on printess products for ajax enabled add to basket actions.

= 1.6.14 =
* Added: Non variable products now write their attribute values to form fields at production time

= 1.6.15 =
* Fixed: Fixed broken approve buttons in admin order view for non variable products

= 1.6.16 =
* Fixed: Fixed broken "Edit order line item" Link in admin order detail view for variation products.

= 1.6.17 =
* Fixed: Fixed broken "Edit order line item" Link in admin order detail view that opened the base design without the customer changes.

= 1.6.18 =
* Fixed: Fixed broken "Edit order line item" Link in admin order detail view that opened the base design without the customer changes.

= 1.6.19 =
* Fixed: Fixed issues with editor lost startup settings that have been provided directly inside the editor embed url.

= 1.6.20 =
* Fixed: Now, editor does not open in case the customer did not select values for each variant relevant option.

= 1.6.21 =
* Fixed: Changing price relevant form fields inside the editor did not affect WooCommerce attribute values in case the label auto mapping was used and the attribute name contained non ascii characters

= 1.6.22 =
* Added: Added experimental support for the new panel UI

= 1.6.23 =
* Added: Added support for output file configuration

= 1.6.24 =
* Fixed: Fixed possible issues with some products where the global dropship product definition id override hasn't been applied correctly.
* Added: Added support for document thumbnail widths / heights of up to 1000 pixels.

= 1.6.25 =
* Fixed: 1.6.24 introduced issues with unparsable product definition id's that are specified directly inside the product configuration.

= 1.6.26 =
* Added: Added support for dropship variables without having to create template form fields

= 1.6.27 =
* Fixed: Fixed broken variant handling during saving of designs while not being logged in (variant settings got lost during the login process when saving a design)

= 1.6.28 =
* Added: Added support for the new theme blocks inside the shopping basket

= 1.6.29 =
* Fixed issues with keyboard inputs in case the keyboard input focus is required without having the user to click on input elements within the editor before.
* Added: Added support for item usage (Different pricing depending on numeric form field values)

= 1.6.30 =
* Changed: Removed experimental text from panel ui

= 1.6.31 =
* Fixed: Fixed mobile display issues of Panel UI under WooCommerce

= 1.6.32 =
* Added: Added Support for displaying form field values inside every order.

= 1.6.33 =
* Fixed: Fixed broken variant handling in item usage pricing

= 1.6.34 =
* Fixed: Fixed broken legal text
* Fixed: Fixed broken price display when using Panel UI

= 1.6.35 =
* Fixed: Fixed broken cart redirect back to the cart page after editing a cart item.
* Fixed: Fixed broken deletion of the original cart item after editing an item which resulted always in 2 cart items with each edit.

= 1.6.36 =
* Fixed: fixed timing issues when trying to add saved designs into the basket

= 1.6.37 =
* Added Price callback to manually control the prices displayed inside the editor.

= 1.6.38 =
* Added support for pushing in user values and user acf fields as form field values automatically

= 1.6.40 =
* Added support for auto importing image url form field values

= 1.6.41 =
* Fixed php warning with missing array keys in printessBlockIntegrations.php

= 1.6.42 =
* Fixed basket integration on "slow" rendering themes

= 1.6.43 =
* Added variant Support for controlling page count in books

= 1.6.44 =
* Added support to auto forward ACF fields and global product attributes into template form fields at the time the customer opens the buyer side.
* Added support for editing (replacing) save tokens in orders
* Shopping cart now blocks add to cart actions on products that are configured as printess products but are missing the printess specific settings like the save token to prevent adding items to the cart that were not personalized before.
* End- customers can now provide display names for line items while editing / adding designs to the cart
* Fixed bug in Save Dailog that sent an unpersonalized product to the shopping cart instead of saving the current design in case the enter key was hit inside the save dialog.

= 1.6.45 =
* Fixed issues with wrong parameter count on card item validation callback in some WooCommerce versions.
* Fixed wrong spelled variable name

= 1.6.46 =
- Fixed issues with replacing save tokens in Admin order view

= 1.6.47 =
- Added header block to save design and display name dialogs
- Added option to activate warning on page change / page reload while the editor is open

= 1.6.48 =
- Removed unused WooCommerce Cart Hook

= 1.6.49 =
- Fixed broken editing of order line items
- Fixed broken editing of save tokens in order line items

= 1.6.50 =
- Fixed issues with "Personalized product without personalization was added to the cart" warning that appeared on some products that have not been configured as printess items.

= 1.6.51 =
- Added option to order line items to reproduce single items

= 1.6.52 =
- Added option to printess settings to disable the basket warning about unpersonalized items added to the cart that should be personalized.

= 1.6.53 =
- Added support for merge templates inside variants

= 1.6.54 =
- Added option to use ACF field names instead of labels while assigning form field values
- Fixed variant option to use given template name as merge template for variants where not all variants use the template name as merge template

= 1.6.55 =
- fixed: broken thumbnail retrieval on save actions in PanelUi
- added: save token timeouts are automtaically extended after replacing the original save token in the admin order view
- added: admin order view / customer order view are now displaying the expiration date of the save tokens
- fixed: saved designs do now display the correct timeout date format that is configured inside the wordpress date / time settings
- added: it is now possible to specify form field mappings for ACF fields

= 1.6.56 =
- Added: support for showing a save reminder after a given amount of minutes
- Added: Order views now display the save token end date
- Fixed: Replaced save tokens will also now have the correct token life time configured inside the printess settings

= 1.6.57 =
- Fixed bug that came in 1.6.56 in saving that did not save the current save token to the list of saved designs.

= 1.6.58 =
- Fixed wrong BillingCity variable name that prevented billing city to be pushed into the buyer side of the editor.

= 1.6.59 =
- Fixed cart sorting for shopping cart items that are not of type object but of type array.

= 1.6.60 =
- Fixed wrong behaviour in PanelUi that did not hide the price when it was configured to be hidden.
- Saving dialog, saving reminder dialog and provide design name dialog are now accessible.

= 1.6.61 =
- Cancel button is now not red anymore in save dialog

= 1.6.62 =
- Fixed broken saving functionality while trying to trap focus events on save dialog

= 1.6.63 =
- Fixed parsing of serialized json configuration for merge templates in case a json string was provided as merge template name
- Fixed css for saving overlay thats displayed during saving a design to the customer account.

= 1.6.64 =
- Fixed improper handling of cart item sorting for some users that have cart items that are not printess cart items and have object type cart items instead of array type cart items

= 1.6.65 =
- Fixed: Fixed bug that saved a wrong variant in case the current user is not logged in and clicks on save. Before, the default variant was used instead of the current selected variant.

= 1.6.66 =
- Fixed bug that did not clear the exchange id cache when using panel Ui
- Fixed PHP warnings with referenced printess plugin files that could not be found by replacing include_once calls with require_once.
- Fixed broken add to cart when using specific product types or specific plugins that might chaneg the data type of product meta data
- PanelUi is now the standard for newly created products

= 1.6.67 =
 - Fixed error logging for failed template name retrieval, so that it is now called in case the template name could not be retrieved due to wrong data types
 
= 1.6.68 =
 - Fixed broken file include with wrong file path

= 1.6.69 =
 - Added basic tracking events to dom: "printess:editor_opened_new_design", "printess:editor_opened_save_token", "printess:editor_closed_without_add_to_cart","printess:design_saved","printess:add_to_cart_clicked" are now sent to DOM via window.dispatchEvent and can be received using document.addEventListener

= 1.6.70 =
 - Changed save token live time extension from old deprecated api call to newer api's  (internal technical change).
 - Fixed user id forwarding to use strings instead of numbers (internal technical change).

= 1.6.71 =
 - Added confirmation message before deletion of saved designs
 - Added WooCommerce logging for saving / replacing / deletion of saved designs
 - Added option to disable auto import of image urls inside form field values

= 1.6.72 =
 - Added save token to error message in case saving failed on network / server level.

= 1.6.73 =
 - Added support for using data table record count as product quantity (quantity selector must be hidden [not removed!] from product page and hidden / removed from shopping basket)

= 1.6.74 =
 - Added additional basket item property printess_hide_quantity for products that have use record count as quantity activated.

= 1.6.75 =
 - Fixed bug in save dialog that triggered a considerable amount of add design calls on WooCommerce in case the user pressed enter inside the save dialog instead of clicking on the save button. This could result in older versions being saved and double entries inside the list of saved designs on the user account page.

= 1.6.76 =
 - Added error message when clicking on save in case ther current product page does not have a valid variant set (e.g. if there are issues with price relevant form fields)
 - Fixed pager inside the customer view of saved designs so that the next page button is also displayed if the current dispalyed page is larger than 1

= 1.6.77 =
 - Added some debug code to test invalid page counts when saving designs on buyer side.

= 1.6.78 =
 - Extended debug code to test invalid page counts when saving designs on buyer side.

= 1.6.79 =
 - Extended debug code to test invalid page counts when saving designs on buyer side.

= 1.6.80 =
 - Extended debug code to test invalid page counts when saving designs on buyer side.

= 1.6.81 =
 - Now when saving and invalid product variant options are selected, an error will appear that the current state can not ber saved due to errors

= 1.6.82 =
 - Fixed bug where the product option "Record count is quantity" could not be deactivated after beeing activated.

= 1.6.83 =
 - Added retry logic for saved designs that where not stored on WooCOmmerce server in case of network connection issues etc.

= 1.6.84 =
 - Customer Billing details that can be forwarded automatically to the editor uppon opening are now also pushed in under the Customer prefix e.g.: CustomerFirstname, CustomerAddress1
 - Fixed WooCommerce Warnings on product page regarding deprecated address retrieval 

= 1.6.85 =
 - Customer Billing details that can be forwarded automatically to the editor uppon opening are now also pushed in under the _Customer prefix e.g.: _CustomerFirstname, _CustomerAddress1

= 1.6.86 =
 - Renamed _Customer prefix to "Client"

= 1.6.87 =
 - Made plugin Wordpress 7 compatible

= 1.6.89 =
 - Editing of order line items is now using the PanelUi as editor.

= 1.6.90 =
 - Fixed missing forwarding of max basket thumbnail width / height to Printess PanelUi

= 1.6.91 =
 - Fixed issues with stored save token life time on saved designs that have not been updated correctly on all save token updates.

= 1.6.92 =
 - Fixed issues with saved designs where the life time of an ordered saved design was updated inside the database but the original underlying save token was not extended.

= 1.6.93 =
 - Added error handling around getting drop ship info to prevent breaking the product page.

= 1.6.94 =
 - Fixed silently swallowed error messages.

= 1.6.95 =
 - Fixed inconsistent version metadata that stopped WordPress from offering the latest update.
 - Removed the WooCommerce.com marketplace header, which caused misleading "connect your store" notices on the plugins screen.

= 1.6.96 =
 - Declared WooCommerce as a required plugin (WordPress 6.5+), so the plugin can only be activated while WooCommerce is active.

= 1.6.97 =
 - Fixed a PHP warning ("Trying to access array offset on null") logged when saving a variable product whose variations have no merge template ticked.

= 1.6.98 =
 - Fixed a blank page when approving an order line, checking its production status or saving an edited one: a failing Printess request (network error, expired service token, deleted product) threw an uncaught exception.
 - Added: such failures are now written to the WooCommerce log under "printess-editor", added as an order note, and shown as an error notice on the order screen, instead of breaking the page.
 - Fixed: a Printess failure while an order moves to processing can no longer break that status change.

= 1.7.0 =
 - Changed: the plugin's code was reorganised into a "legacy" folder and brought to the WordPress coding standards. Settings, products, orders, saved designs and the storefront work exactly as before.
 - Changed: the plugin's JavaScript and CSS files now carry the plugin version, so browsers load the new files after an update instead of a cached copy.
 - Added: saved designs that expired more than 30 days ago are now deleted once a week (WooCommerce → Status → Scheduled Actions, "printess-editor"). On a shop with many old saved designs, the first run removes all of the expired ones at once.
 - Fixed: HTTPS certificate checks are no longer turned off when the debug setting is on.
 - Fixed: the Printess icon in the admin menu.
 - Fixed: ordering a saved design extended its lifetime at Printess twice.
 - Fixed: the admin order screen and the customer's order view no longer break when Printess cannot be reached or refuses the service token; the save token's expiry date is then left empty.
 - Fixed: a malformed link token after login, or a Printess callback for an order or line that no longer exists, caused a fatal error.
 - Fixed: a design saved during login (save first, then log in) is kept for the configured lifetime instead of 30 days.
 - Fixed: on shops with HPOS, the production data now includes the customer's account address (the Customer… fields), as it already did on shops without HPOS.
 - Fixed: the Edit link in the mini-cart now carries the design name.
 - Fixed: saving a design from the editor did nothing on variable products whose attributes are defined on the product itself (custom attributes); the browser reported "Cannot read properties of null (reading 'includes')".
 - Fixed: after a design in the cart was edited and added again, removing a cart line could break the cart and mini-cart blocks with an error message ("Unexpected token"). The note "This item was edited. Consider removing it from your cart." is now shown as a normal cart detail on the original line, in the classic cart as well as the cart and mini-cart blocks.
 - Removed: code that nothing used.

= 2.0.0-beta.1 =
 - Added: the plugin now carries two engines. Version 1 is the integration shops have used until now, unchanged; version 2 is a complete rewrite. Shops that used version 1 stay on it after the update; fresh installations start on version 2 (WordPress 6.5 and WooCommerce 9.0 or newer).
 - Added: Printess → Engine shows which engine runs, lists what a switch to version 2 changes for the shop, compares the settings of both engines and copies them over in either direction, with a backup. `define( 'PRINTESS_ENGINE', 'legacy' );` in wp-config.php pins an engine.
 - Added (version 2): classic themes, block themes and page builders, including the Cart, Checkout and Mini-Cart blocks; the design reaches the cart through the theme's form, the Store API or a direct request, and a theme compatibility report shows which one the shop uses.
 - Added (version 2): settings screens for connection, editor, production and storefront, with pickers that read the Printess account (templates, editor themes and languages, print settings, photobook themes, impositions, dropshipping product definitions, layout snippets, form fields).
 - Added (version 2): variants and form fields kept in sync both ways, templates and merge templates per variation, photo book page counts per variant, SlimUi per product.
 - Added (version 2): pricing from form fields, prices per item, circulation (prints per table row) and the record count of a data table as the quantity.
 - Added (version 2): edit from the cart, saved designs with a save reminder, reorder from past orders, preset form fields from the customer's account and Advanced Custom Fields, image import from URLs, tracking events in the browser.
 - Added (version 2): production on payment or after approval, status checks, print file downloads, the merchant's editor for an ordered design, dropshipping and producing a line again.
 - Added: orders sent to production by either engine keep reporting back after a switch, and version 1's saved designs and order lines are shown and handled by version 2.
 - Changed: WooCommerce tested up to 11.2.

== Upgrade Notice ==

= 1.7.0 =
Internal restructuring with no change in behaviour. New: a weekly job deletes saved designs that expired more than 30 days ago.

= 2.0.0-beta.1 =
Beta of version 2.0. Shops that used version 1 keep running it after the update, unchanged. Version 2 is opt-in under Printess → Engine, and switching back is possible at any time.
