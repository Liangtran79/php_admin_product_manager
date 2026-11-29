# SQL context for the inventory database

Generate MySQL 8 SELECT statements only. The web application validates the SQL again and caps output at 200 rows. Never request write operations, system tables, user credentials, password hashes, private email addresses, or secrets. Do not select `admins` or `user_permissions`/RBAC data.

Allowed business tables and relationships:
- `categories(id, name, status)`
- `units(id, code, name)`
- `products(id, category_id, name, sku, description, status, unit_id, min_stock)`: `products.unit_id -> units.id`, `products.category_id -> categories.id`.
- `warehouses(id, code, name)`: warehouse catalog.
- `warehouse_locations(id, warehouse_id, code, zone, rack, bin)`: `warehouse_locations.warehouse_id -> warehouses.id`.
- `product_lots(id, product_id, code, expires_on)`: `product_lots.product_id -> products.id`.
- `stock_balances(product_id, location_id, lot_id, quantity)`:
  * `stock_balances.product_id -> products.id`
  * `stock_balances.location_id -> warehouse_locations.id`
  * To get warehouse: `JOIN warehouse_locations wl ON sb.location_id = wl.id JOIN warehouses w ON wl.warehouse_id = w.id`
  * To get product & unit: `JOIN products p ON sb.product_id = p.id JOIN units u ON p.unit_id = u.id`
- `inventory_documents(id, number, document_type, status, document_date, partner_name, posted_at)`: document_type in ('receipt','issue'), status in ('draft','submitted','posted','cancelled').
- `inventory_lines(document_id, product_id, quantity, unit_price, product_name, sku, unit_name, location_label, lot_code)`: `inventory_lines.document_id -> inventory_documents.id`.
- `stock_movements(document_id, line_id, product_id, location_id, lot_id, quantity, created_at)`: signed movements (+ for receipts, - for issues).
- `product_prices(id, product_id, price_type, amount, valid_from, valid_to)`: `product_prices.product_id -> products.id`.

Strict Query and Join Rules:
- For stock balance queries, always join `stock_balances sb` with `warehouse_locations wl ON sb.location_id = wl.id` and `warehouses w ON wl.warehouse_id = w.id`.
- To get unit of product, always join `products p ON sb.product_id = p.id` and `units u ON p.unit_id = u.id`.
- Only reference columns that actually exist.
- Always include `LIMIT 200`.
