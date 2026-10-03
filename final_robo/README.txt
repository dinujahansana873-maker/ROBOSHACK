ROBOSHACK ADVANCED PROJECT - UPDATED (v2: Payment Gateway)

Main improvements in this version:
1. Admin can upload product images directly from the computer.
2. Drag-and-drop image area with live preview.
3. JPG, PNG, WEBP and GIF supported.
4. Maximum image size: 5MB.
5. Uploaded files are stored in assets/uploads/.
6. Admin can edit product details and replace product images.
7. Admin can delete products and uploaded images.
8. Central logout.php works from storefront, account and admin pages.
9. Logout clears the PHP session and returns to the homepage.
10. Dark/Light mode toggle works across the whole project and remembers the choice in localStorage.
11. Admin order status changes are shown in the user's My Account order page.
12. Product catalog now shows image thumbnails, stock badges and edit/view/delete actions.
13. NEW: Checkout now offers Cash on Delivery and real PayHere Online Payment.
14. NEW: PayHere Checkout API integration using Merchant ID 1238385, server-side hash generation,
    verified server-to-server payment notifications, and PayHere Payment IDs.
15. NEW: Orders + payments are tracked together — My Account and the Admin
    Orders tab both show payment method and payment status.
16. NEW: Admin can mark a Cash on Delivery order as "cash collected" once the
    rider hands over the payment.
17. FIXED: products.old_price column name mismatch that broke Add/Edit Product.
18. FIXED: database name mismatch (roboshacka vs roboshack) that broke the DB connection.
19. FIXED: login.php/register.php read/write a `role` column on `users` that
    did not exist in the old roboshack.sql (admin login was also stored in a
    separate, never-queried `admins` table). Every login or signup attempt
    failed with a MySQL error. roboshack.sql now has `users.role` and the
    ready-made admin account lives in `users` with role='admin'.
20. FIXED: Admin > Add New Product never set `products.slug`, which is
    NOT NULL UNIQUE — every "Add Product" submission crashed with a database
    error. admin/index.php now auto-generates a unique slug from the product
    name.
21. NEW: Redesigned admin panel — SVG icon sidebar with an active-tab rail,
    a real 7-day orders/sales trend chart on the dashboard, order status
    filter chips, and a live search box for the Orders and Products tables.

ABOUT THE PAYMENT GATEWAY (IMPORTANT)
--------------------------------------
The card payment flow is a realistic SANDBOX/DEMO gateway built for this
project — it validates card format (Luhn check, expiry, CVV) and simulates
an approval/decline exactly like a real processor's test mode, but it does
NOT contact any real bank or card network, and no real money moves. This is
the same approach real payment providers give developers to build and demo
checkout flows before going live.

Test cards on the card-payment.php screen:
  4242 4242 4242 4242  -> payment approved
  4000 0000 0000 0002  -> payment declined
  (any future expiry date, any 3-digit CVV)

To accept REAL payments later, swap backend/actions/process_card_payment.php's
simulated decision for a real gateway call — PayHere (popular for Sri Lankan
sites) or Stripe are good options — using their PHP SDK and your merchant API
keys. The rest of the flow (order creation, stock locking, payments table)
already works with any gateway.

XAMPP SETUP (first-time install)
---------------------------------
1. Extract this folder into C:\xampp\htdocs\RoboShack_Advanced
2. Start Apache and MySQL in XAMPP.
3. Open http://localhost/phpmyadmin
4. Import database/roboshack.sql — this ONE file creates the database,
   every table, the starter categories, AND a ready-to-use admin login.
5. Open http://localhost/RoboShack_Advanced/

IMPORTANT: database/roboshack.sql drops and recreates all tables when
imported. If you already have products/users/orders you want to keep,
back them up first — re-importing will erase them.

ADMIN LOGIN
-----------
Email: admin@roboshack.lk
Password: admin123
(Already set up by roboshack.sql — no extra setup script needed.)

PRODUCT IMAGE UPLOAD
--------------------
Admin -> Products -> Add New Product -> Product Image -> Choose file -> Add Product.
The selected image is previewed before saving.

If upload fails on a local XAMPP installation, check that:
C:\xampp\htdocs\RoboShack_Advanced\assets\uploads
exists and is writable by the web server.


PAYHERE SETUP
-------------
1. Open:
   backend/config/payhere.php

2. Merchant ID is already configured:
   1238385

3. Add your PayHere Merchant Secret:
   define('PAYHERE_MERCHANT_SECRET', 'YOUR_REAL_MERCHANT_SECRET');

   Get the Merchant Secret from your PayHere account:
   Integrations -> Add Domain/App -> request/approve your domain -> copy the secret.

4. The project is configured for PayHere Sandbox:
   PAYHERE_SANDBOX = true

   When you are ready for live payments, change it to false.

5. IMPORTANT FOR PAYHERE CALLBACKS:
   PayHere cannot send `notify_url` requests to localhost.
   Change PAYHERE_NOTIFY_URL to a public URL, for example:
   https://yourdomain.com/RoboShack_Advanced/backend/payhere/notify.php

   For local development, expose your XAMPP project through a public HTTPS
   tunnel and put that URL into PAYHERE_NOTIFY_URL.

6. The PayHere flow is:
   Checkout -> create Pending order -> PayHere -> verified notify.php callback
   -> Paid/Processing on success OR Failed/Cancelled + stock restoration on failure.

7. Never put the Merchant Secret in JavaScript or in the browser.
   It is kept in backend/config/payhere.php and the payment hash is generated
   on the server.
