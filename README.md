# BookBazaar v3: multi-store bookshop with a shared book master (core PHP + MySQL)

## What's new in v3
- **One book master for every store.** Each book (the work) and each of its editions is stored once. That covers ISBN, publisher, publishing year, MRP, author(s), description, edition, pages, binding and images.
- **Stores sell editions from the master.** A store picks a book and edition, then sets its own **discount in rupees** and its stock. The selling price is always calculated as MRP − discount. It is never stored.
- **Stores can add missing books.** A book a store adds goes into the master and becomes available to every other store. While you type, the form shows matching books that are already in the master, to avoid duplicates. Re-using an existing ISBN is blocked.
- **Ownership rules:**
  - A store can edit a book or edition **only if that store added it**.
  - The **system admin** can edit anything.
  - **Only the system admin can delete** from the master. An edition that has ever been sold is *archived* (hidden everywhere) instead of deleted, so order history stays intact. Archived editions can be restored.
- **For shoppers:** the product page lists *Also available at* (the same edition in other stores, with their prices) and other editions of the book. The shop search covers title, author, publisher and ISBN across all stores.
- Everything from v2 is still here: mobile-first UI, upload progress bar, image links, pagination, descriptions, activity, access and page-visit logs, and the security hardening.

## Upgrading your live site (v1 or v2 → v3)
1. **Back up your database** (phpMyAdmin → Export) **and your files.**
2. Upload the new files. Copy `app/config.sample.php` to `app/config.php` and fill in your database details and `secret`.
3. In config.php, set `'setup_key' => 'some-long-random-text'`.
4. Open `https://your-site/install/migrate.php?key=some-long-random-text`, tick "I have a backup" and run the migration. The migrator does the following:
   - Renames your old tables to `v1_*`. Nothing is deleted.
   - Creates the v3 tables (`install/schema.sql`).
   - Turns each old product into a book, an edition and a store listing. All three keep the old product id, so links like `product.php?productid=11` still work.
   - Keeps the old price as the MRP, with a ₹0 discount.
   - Moves images that were stored inside the database into `uploads/books/` as files.
   - Copies orders and items. The totals it calculates from the items are checked against the old stored totals.
   - Recreates deleted stores that still have orders as inactive "Archived store #N" records and disables their logins. Items whose product was deleted become archived "legacy" editions, so no sale is lost.
5. Set `setup_key` back to `''`. When you're happy with the result, drop the `v1_*` tables in phpMyAdmin.

**Fresh install:** run the same `migrate.php` on an empty database, or import `install/schema.sql`. Then open `install/create_admin.php?key=…` to create the super admin.

Requirements: PHP 8.0+ (pdo_mysql, mbstring, fileinfo, curl; GD recommended), and MariaDB 10.4+ or MySQL 8.0.16+, which enforce CHECK constraints.

## Database design (5NF)

```mermaid
erDiagram
  books ||--o{ book_editions : "has editions"
  books ||--o{ book_contributors : ""
  contributors ||--o{ book_contributors : ""
  books ||--o{ book_categories : ""
  categories ||--o{ book_categories : ""
  languages ||--o{ books : ""
  publishers ||--o{ book_editions : ""
  book_editions ||--o{ edition_images : ""
  stores ||--o{ store_listings : sells
  book_editions ||--o{ store_listings : "sold as"
  stores ||--o{ store_admins : ""
  stores ||--o{ orders : ""
  customers ||--o{ orders : ""
  orders ||--o{ order_items : ""
  book_editions ||--o{ order_items : ""
  stores |o--o{ books : "created_by"
  stores |o--o{ book_editions : "created_by"
```

| Table | Key | Holds facts about |
|---|---|---|
| `books` | id | the work: title, subtitle, language, description, owner store |
| `book_editions` | id (ISBN unique) | one edition: ISBN-13, edition label, publisher, year, MRP, pages, binding, owner store |
| `book_contributors` | (book, contributor, role) | who wrote, edited or translated a work, and in what order |
| `book_categories` | (book, category) | which categories a work belongs to |
| `contributors`, `publishers`, `languages`, `categories` | id / code, unique name | each name stored once |
| `edition_images` | id | the photos of one edition (a file *or* a link — enforced by a CHECK) |
| `store_listings` | id, unique (store, edition) | a store selling an edition: **discount, stock, visibility** |
| `orders` | id | who ordered, where to deliver, status (the **total is not stored**) |
| `order_items` | (order, edition) | quantity, plus the MRP and discount **at the moment of sale** |

Why this is in 5NF:
- **1NF:** every value is atomic. Multiple authors and categories live in their own rows, never as "A, B" in one column.
- **2NF and 3NF:** each non-key column depends only on its own table's whole key:
  - publisher, year and MRP depend on the edition, not the work;
  - description and language depend on the work, not the edition;
  - discount and stock depend on (store, edition);
  - a publisher's or author's name depends on its own id, not on any book.
- **BCNF:** every determinant is a candidate key. ISBN is a separate unique key of `book_editions`, and (store, edition) is the unique key of `store_listings`.
- **4NF:** facts that vary independently are split into separate tables, so no table holds two independent multi-valued facts. A work's contributors and its categories are in two tables, not one `book_contributor_category` table.
- **5NF:** no table can be rebuilt by joining smaller ones. Each many-to-many table is a single binary fact. `book_contributors.role` belongs to the (book, person) pair; it is not a third independent fact.
- **No stored derived values:** selling price = MRP − discount, and order total = Σ qty × (unit_mrp − unit_discount). Both are calculated in SQL (`PRICE_SQL` and `ORDER_TOTAL_SQL` in `app/lib/catalog.php`).
- **`order_items.unit_mrp` and `unit_discount` are not duplicates.** They record what the customer actually paid. If the MRP or the store's discount changes later, old orders must not change.

## Who can do what
| Action | System admin | Store admin |
|---|---|---|
| Browse / search master | ✓ | ✓ |
| Add a book or edition to master | ✓ | ✓ (store becomes the owner) |
| Edit a book or edition | any | only ones its store added |
| Delete or archive from master | ✓ | ✗ |
| Sell an edition (discount, stock, show/hide) | view all shelves | own shelf only |
| Orders | all stores | own store only |

## URLs
- Shop: `/public/` (the site root redirects here)
- Super admin: `/admin/login.php`
- Store admin: `/store-admin/login.php`
