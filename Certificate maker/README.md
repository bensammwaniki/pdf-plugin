# Certificate Lookup & Download

1. Copy this folder to `wp-content/plugins/certificate-lookup` and activate it in WordPress.
2. Open **Certificates**, select the existing database table, choose its unique-number column, and add PDF text placements with placeholders such as `This certificate was awarded to {firstname} on {date_created}`.
3. Open **Certificates → Certificate Template** and select your designed PNG or JPG certificate image from the Media Library.
4. Create a public page and place `[certificate_lookup]` in its content.
5. Visitors enter their unique number, preview the generated PDF, and download it.

The plugin reads directly from the selected table in the configured WordPress database. The image design remains untouched; the plugin overlays only the mapped column values and generates a downloadable PDF.
