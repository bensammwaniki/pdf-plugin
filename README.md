# Certificate Lookup & Download

1. Copy this folder to `wp-content/plugins/certificate-lookup` and activate it in WordPress.
2. Open **Certificates** in the WordPress admin menu and add certificate records.
3. Create a public page and place `[certificate_lookup]` in its content.
4. Open **Certificates → Certificate Template**, select your designed PDF from the Media Library, and set the field coordinates in millimetres.
5. Visitors enter their unique certificate number, verify the matching record, and download a filled PDF certificate.

The plugin stores records in the WordPress database table `{prefix}_cld_certificates`. The PDF design remains untouched; the plugin overlays each certificate's database values at the saved coordinates.
