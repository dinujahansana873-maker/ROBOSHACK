<?php
session_start();
require_once __DIR__ . '/../backend/config/database.php';
require_once __DIR__ . '/../backend/helpers/auth.php';
require_admin();

$tab = $_GET['tab'] ?? 'dashboard';
$editId = (int)($_GET['edit'] ?? 0);
$allowedStatus = ['Pending','Processing','Confirmed','Shipped','Delivered','Cancelled'];
$allowedTabs = ['dashboard','orders','products','categories'];
if (!in_array($tab, $allowedTabs, true)) $tab = 'dashboard';

function upload_product_image(string $field, ?string $oldImage = null): ?string {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return $oldImage;
    }

    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Image upload failed. Please choose the image again.');
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception('Image is too large. Maximum size is 5MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif'
    ];
    if (!isset($allowed[$mime])) {
        throw new Exception('Only JPG, PNG, WEBP and GIF images are allowed.');
    }

    $uploadDir = __DIR__ . '/../assets/uploads/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
        throw new Exception('Could not create the image upload folder.');
    }

    $filename = 'product_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
    $destination = $uploadDir . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new Exception('Could not save the uploaded image. Check folder permissions.');
    }

    // Return a browser-relative path, not a server filesystem path.
    return 'assets/uploads/' . $filename;
}

function delete_uploaded_image(?string $path): void {
    if (!$path || strpos($path, 'assets/uploads/') !== 0) return;
    $file = __DIR__ . '/../' . $path;
    if (is_file($file)) @unlink($file);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'status') {
            $id = (int)($_POST['order_id'] ?? 0);
            $status = $_POST['status'] ?? '';
            if (!$id || !in_array($status, $allowedStatus, true)) throw new Exception('Invalid order status.');
            $q = $conn->prepare('UPDATE orders SET status=? WHERE id=?');
            $q->bind_param('si', $status, $id);
            $q->execute();
            flash('success', 'Order #' . $id . ' status updated to ' . $status . '.');
            header('Location: index.php?tab=orders');
            exit;
        }

        if ($action === 'mark_paid') {
            $id = (int)($_POST['order_id'] ?? 0);
            if (!$id) throw new Exception('Invalid order.');
            $q = $conn->prepare("UPDATE payments SET status='Paid', paid_at=NOW() WHERE order_id=? AND payment_method='Cash on Delivery'");
            $q->bind_param('i', $id);
            $q->execute();
            flash('success', 'Order #' . $id . ' marked as cash collected.');
            header('Location: index.php?tab=orders');
            exit;
        }

        if ($action === 'product_save') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $price = (float)($_POST['price'] ?? 0);
            $old = trim($_POST['old_price'] ?? '') === '' ? null : (float)$_POST['old_price'];
            $stock = max(0, (int)($_POST['stock'] ?? 0));
            $cat = (int)($_POST['category_id'] ?? 0);
            $oldImage = trim($_POST['existing_image'] ?? 'assets/images/product-placeholder.svg');

            if ($name === '' || $price < 0 || !$cat) throw new Exception('Please complete the product fields.');

            $image = upload_product_image('product_image', $oldImage) ?: 'assets/images/product-placeholder.svg';

            if ($id) {
                $q = $conn->prepare('UPDATE products SET category_id=?,name=?,description=?,price=?,old_price=?,image=?,stock=? WHERE id=?');
                $q->bind_param('issddssi', $cat, $name, $desc, $price, $old, $image, $stock, $id);
                $q->execute();
                if ($image !== $oldImage) delete_uploaded_image($oldImage);
                flash('success', 'Product updated successfully.');
            } else {
                // products.slug is NOT NULL UNIQUE — build one from the name
                // plus a short random suffix so two products with the same
                // name never collide.
                $base = strtolower(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-'));
                if ($base === '') $base = 'product';
                $slug = $base . '-' . bin2hex(random_bytes(3));

                $q = $conn->prepare('INSERT INTO products(category_id,name,slug,description,price,old_price,image,stock) VALUES(?,?,?,?,?,?,?,?)');
                $q->bind_param('isssddsi', $cat, $name, $slug, $desc, $price, $old, $image, $stock);
                $q->execute();
                flash('success', 'Product added successfully.');
            }
            header('Location: index.php?tab=products');
            exit;
        }

        if ($action === 'product_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $q = $conn->prepare('SELECT image FROM products WHERE id=?');
            $q->bind_param('i', $id);
            $q->execute();
            $product = $q->get_result()->fetch_assoc();
            $q = $conn->prepare('DELETE FROM products WHERE id=?');
            $q->bind_param('i', $id);
            $q->execute();
            if ($product) delete_uploaded_image($product['image']);
            flash('success', 'Product deleted successfully.');
            header('Location: index.php?tab=products');
            exit;
        }

        if ($action === 'category_save') {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new Exception('Category name is required.');
            $q = $conn->prepare('INSERT INTO categories(name) VALUES(?)');
            $q->bind_param('s', $name);
            $q->execute();
            flash('success', 'Category added.');
            header('Location: index.php?tab=categories');
            exit;
        }

        if ($action === 'category_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $q = $conn->prepare('DELETE FROM categories WHERE id=?');
            $q->bind_param('i', $id);
            $q->execute();
            flash('success', 'Category deleted.');
            header('Location: index.php?tab=categories');
            exit;
        }
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        header('Location: index.php?tab=' . urlencode($tab));
        exit;
    }
}

$stats = [];
$stats['products'] = (int)$conn->query('SELECT COUNT(*) c FROM products')->fetch_assoc()['c'];
$stats['users'] = (int)$conn->query('SELECT COUNT(*) c FROM users')->fetch_assoc()['c'];
$stats['orders'] = (int)$conn->query('SELECT COUNT(*) c FROM orders')->fetch_assoc()['c'];
$stats['sales'] = (float)$conn->query("SELECT COALESCE(SUM(total_amount),0) c FROM orders WHERE status<>'Cancelled'")->fetch_assoc()['c'];
$stats['pending'] = (int)$conn->query("SELECT COUNT(*) c FROM orders WHERE status='Pending'")->fetch_assoc()['c'];
$stats['card_sales'] = (float)$conn->query("SELECT COALESCE(SUM(amount),0) c FROM payments WHERE payment_method IN ('Card','Online') AND status='Paid'")->fetch_assoc()['c'];
$stats['cod_orders'] = (int)$conn->query("SELECT COUNT(*) c FROM payments WHERE payment_method='Cash on Delivery' AND status='Pending'")->fetch_assoc()['c'];

// Last 7 days of orders/sales for the dashboard trend chart.
$trendRaw = [];
$tr = $conn->query(
    "SELECT DATE(created_at) d, COUNT(*) c, COALESCE(SUM(total_amount),0) s
     FROM orders WHERE created_at >= (CURDATE() - INTERVAL 6 DAY)
     GROUP BY DATE(created_at)"
);
while ($row = $tr->fetch_assoc()) { $trendRaw[$row['d']] = $row; }
$trend = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $trend[] = [
        'label' => date('D', strtotime($d)),
        'orders' => (int)($trendRaw[$d]['c'] ?? 0),
        'sales' => (float)($trendRaw[$d]['s'] ?? 0),
    ];
}
$trendMax = max(1, ...array_column($trend, 'orders'));

$orders = $conn->query(
    'SELECT o.*, p.payment_method, p.status payment_status, p.transaction_id, p.card_brand, p.card_last4
     FROM orders o LEFT JOIN payments p ON p.order_id = o.id
     ORDER BY o.created_at DESC'
);
$products = $conn->query('SELECT p.*, c.name category FROM products p LEFT JOIN categories c ON c.id=p.category_id ORDER BY p.id DESC');
$cats = $conn->query('SELECT * FROM categories ORDER BY name');

$editProduct = null;
if ($editId) {
    $q = $conn->prepare('SELECT * FROM products WHERE id=?');
    $q->bind_param('i', $editId);
    $q->execute();
    $editProduct = $q->get_result()->fetch_assoc();
    if (!$editProduct) $editId = 0;
}

$pageTitle = 'Admin Dashboard';
$base = '../';
include __DIR__ . '/../includes/header.php';
?>

<svg width="0" height="0" style="position:absolute">
  <defs>
    <symbol id="ic-dash" viewBox="0 0 24 24"><path d="M4 13h6V4H4v9Zm0 7h6v-5H4v5Zm10 0h6V11h-6v9Zm0-16v5h6V4h-6Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></symbol>
    <symbol id="ic-box" viewBox="0 0 24 24"><path d="M3.5 7.5 12 3l8.5 4.5v9L12 21l-8.5-4.5v-9Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M3.8 7.7 12 12l8.2-4.3M12 12v9" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></symbol>
    <symbol id="ic-chip" viewBox="0 0 24 24"><rect x="7" y="7" width="10" height="10" rx="1.3" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9 3v2.4M12 3v2.4M15 3v2.4M9 21v-2.4M12 21v-2.4M15 21v-2.4M3 9h2.4M3 12h2.4M3 15h2.4M21 9h-2.4M21 12h-2.4M21 15h-2.4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
    <symbol id="ic-tag" viewBox="0 0 24 24"><path d="M11.5 3.5H5a1.5 1.5 0 0 0-1.5 1.5v6.5a1.5 1.5 0 0 0 .44 1.06l8 8a1.5 1.5 0 0 0 2.12 0l6.5-6.5a1.5 1.5 0 0 0 0-2.12l-8-8a1.5 1.5 0 0 0-1.06-.44Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="8.2" cy="8.2" r="1.4" fill="currentColor"/></symbol>
    <symbol id="ic-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M3.5 12h17M12 3.5c2.3 2.3 3.5 5.3 3.5 8.5s-1.2 6.2-3.5 8.5c-2.3-2.3-3.5-5.3-3.5-8.5S9.7 5.8 12 3.5Z" fill="none" stroke="currentColor" stroke-width="1.8"/></symbol>
    <symbol id="ic-exit" viewBox="0 0 24 24"><path d="M9 21H5a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h4M16 17l5-5-5-5M21 12H9" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="ic-search" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m20 20-4.35-4.35" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
    <symbol id="ic-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></symbol>
  </defs>
</svg>

<div class="admin-layout">
    <aside class="admin-side">
        <div class="admin-brand"><svg class="icon" width="22" height="22"><use href="#ic-chip"/></svg> ROBO<span>ADMIN</span></div>
        <p class="mini">Management Console</p>
        <nav class="side-nav">
            <a class="<?= $tab==='dashboard'?'active':'' ?>" href="index.php"><svg class="icon"><use href="#ic-dash"/></svg><span>Dashboard</span></a>
            <a class="<?= $tab==='orders'?'active':'' ?>" href="index.php?tab=orders"><svg class="icon"><use href="#ic-box"/></svg><span>Orders</span><?php if($stats['pending']): ?><b class="side-count"><?= $stats['pending'] ?></b><?php endif; ?></a>
            <a class="<?= $tab==='products'?'active':'' ?>" href="index.php?tab=products"><svg class="icon"><use href="#ic-chip"/></svg><span>Products</span></a>
            <a class="<?= $tab==='categories'?'active':'' ?>" href="index.php?tab=categories"><svg class="icon"><use href="#ic-tag"/></svg><span>Categories</span></a>
        </nav>
        <div class="side-divider"></div>
        <nav class="side-nav">
            <a href="../index.php"><svg class="icon"><use href="#ic-globe"/></svg><span>Storefront</span></a>
            <a class="admin-logout" href="../logout.php" data-logout><svg class="icon"><use href="#ic-exit"/></svg><span>Logout</span></a>
        </nav>
    </aside>

    <main class="admin-main">
        <div class="container" style="width:100%">
            <div class="admin-topbar">
                <div>
                    <span class="mini">Management Console</span>
                    <h1><?= e(ucfirst($tab)) ?></h1>
                </div>
                <div class="admin-actions">
                    <?php if(in_array($tab,['orders','products'],true)): ?>
                    <div class="admin-search">
                        <svg class="icon"><use href="#ic-search"/></svg>
                        <input type="text" id="tableSearch" placeholder="<?= $tab==='orders'?'Search orders...':'Search products...' ?>">
                    </div>
                    <?php endif; ?>
                    <button type="button" class="theme-toggle" data-theme-toggle><span class="theme-icon">☾</span><span class="theme-label">Dark</span></button>
                    <div class="admin-avatar" title="Administrator">A</div>
                </div>
            </div>

            <?php if($m=get_flash('success')): ?><div class="flash"><?=e($m)?></div><?php endif; ?>
            <?php if($m=get_flash('error')): ?><div class="flash error"><?=e($m)?></div><?php endif; ?>

            <?php if($tab==='dashboard'): ?>
                <div class="bento">
                    <div class="stat-card stat-card--wide">
                        <div class="stat-card-head">
                            <div><span class="mini">Sales, non-cancelled</span><strong>Rs. <?=number_format($stats['sales'],2)?></strong></div>
                            <svg class="icon stat-icon"><use href="#ic-dash"/></svg>
                        </div>
                        <div class="trend-chart">
                            <?php foreach($trend as $t): $h = max(6, round(($t['orders']/$trendMax)*100)); ?>
                            <div class="trend-bar-wrap" title="<?=e($t['label'])?>: <?=$t['orders']?> orders, Rs. <?=number_format($t['sales'],2)?>">
                                <div class="trend-bar" style="--h:<?=$h?>%"></div>
                                <span class="mini"><?=e($t['label'])?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="muted trend-caption">Orders placed over the last 7 days</p>
                    </div>
                    <div class="stat-card">
                        <svg class="icon stat-icon"><use href="#ic-box"/></svg>
                        <span class="mini">Orders</span><strong><?=$stats['orders']?></strong>
                        <small><?=$stats['pending']?> pending</small>
                    </div>
                    <div class="stat-card">
                        <svg class="icon stat-icon"><use href="#ic-chip"/></svg>
                        <span class="mini">Products</span><strong><?=$stats['products']?></strong>
                        <small>in catalog</small>
                    </div>
                    <div class="stat-card">
                        <svg class="icon stat-icon"><use href="#ic-tag"/></svg>
                        <span class="mini">Users</span><strong><?=$stats['users']?></strong>
                        <small>registered</small>
                    </div>
                    <div class="stat-card">
                        <svg class="icon stat-icon"><use href="#ic-globe"/></svg>
                        <span class="mini">Online payments</span><strong>Rs. <?=number_format($stats['card_sales'],2)?></strong>
                        <small>via gateway</small>
                    </div>
                    <div class="stat-card">
                        <svg class="icon stat-icon"><use href="#ic-exit"/></svg>
                        <span class="mini">Cash on delivery</span><strong><?=$stats['cod_orders']?></strong>
                        <small>awaiting collection</small>
                    </div>
                </div>

                <div class="admin-welcome form-box">
                    <div><span class="mini">Store control center</span><h2>Manage your RoboShack store</h2><p class="muted">Add products with real images, update stock, manage categories and change order status. Customers see order status updates immediately in My Account.</p></div>
                    <a class="btn" href="index.php?tab=products"><svg class="icon"><use href="#ic-plus"/></svg> Add Product</a>
                </div>

                <div class="form-box" style="margin-top:25px">
                    <div class="section-head"><div><h2>Recent Orders</h2><p class="muted">Latest customer activity</p></div><a href="index.php?tab=orders">View all →</a></div>
                    <div class="table-wrap"><table class="table"><tr><th>ID</th><th>Customer</th><th>Total</th><th>Payment</th><th>Status</th><th>Action</th></tr>
                    <?php $n=0; while($o=$orders->fetch_assoc()): if($n++>=8) break; ?>
                        <tr><td>#<?=$o['id']?></td><td><?=e($o['customer_name'])?><br><span class="mini"><?=e($o['email'])?></span></td><td>Rs. <?=number_format($o['total_amount'],2)?></td><td><span class="mini"><?=e($o['payment_method'] ?? 'COD')?></span></td><td><span class="status <?=e(strtolower($o['status']))?>"><?=e($o['status'])?></span></td><td><a class="table-action" href="index.php?tab=orders">Manage</a></td></tr>
                    <?php endwhile; ?></table></div>
                </div>

            <?php elseif($tab==='orders'): ?>
                <div class="form-box">
                    <div class="section-head"><div><h2>Order Management</h2><p class="muted">Update an order and the customer account will show the new status.</p></div></div>
                    <div class="filter-chips" id="statusFilters">
                        <button type="button" class="chip active" data-status="all">All</button>
                        <?php foreach($allowedStatus as $s): ?>
                        <button type="button" class="chip" data-status="<?=strtolower($s)?>"><?=$s?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="table-wrap"><table class="table" id="ordersTable"><tr><th>Order</th><th>Customer</th><th>Address</th><th>Total</th><th>Payment</th><th>Status</th><th>Update</th></tr>
                    <?php while($o=$orders->fetch_assoc()): ?>
                        <tr data-status="<?=e(strtolower($o['status']))?>">
                            <td><strong>#<?=$o['id']?></strong><br><span class="mini"><?=date('d M Y H:i',strtotime($o['created_at']))?></span></td>
                            <td><?=e($o['customer_name'])?><br><span class="mini"><?=e($o['email'])?></span></td>
                            <td><?=e($o['address'])?><br><?=e($o['city'])?></td>
                            <td><strong>Rs. <?=number_format($o['total_amount'],2)?></strong></td>
                            <td>
                                <span class="mini"><?=e($o['payment_method'] ?? 'Cash on Delivery')?></span><br>
                                <span class="status <?=strtolower($o['payment_status'] ?? '')==='paid'?'delivered':'pending'?>"><?=e($o['payment_status'] ?? 'Pending')?></span>
                                <?php if(($o['payment_method'] ?? '')==='Card'): ?><br><span class="mini">•••• <?=e($o['card_last4'])?></span><?php elseif(($o['payment_method'] ?? '')==='Online'): ?><br><span class="mini">PayHere · <?=e($o['transaction_id'] ?? '')?></span>
                                <?php elseif(strtolower($o['payment_status'] ?? '')==='pending'): ?>
                                    <form method="post" style="margin-top:6px"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="mark_paid"><input type="hidden" name="order_id" value="<?=$o['id']?>"><button class="btn light" type="submit" style="padding:6px 10px;font-size:12px">Mark cash collected</button></form>
                                <?php endif; ?>
                            </td>
                            <td><span class="status <?=e(strtolower($o['status']))?>"><?=e($o['status'])?></span></td>
                            <td><form method="post" class="status-form"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="status"><input type="hidden" name="order_id" value="<?=$o['id']?>"><select name="status"><?php foreach($allowedStatus as $s): ?><option <?=strcasecmp($s,$o['status'])===0?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn" type="submit">Save</button></form></td>
                        </tr>
                    <?php endwhile; ?></table></div>
                </div>

            <?php elseif($tab==='products'): ?>
                <div class="form-box product-admin-form">
                    <div class="section-head">
                        <div><span class="mini">Product catalog</span><h2><?= $editProduct ? 'Edit Product' : 'Add New Product' ?></h2><p class="muted">Upload a real product image directly from your computer.</p></div>
                        <?php if($editProduct): ?><a class="btn light" href="index.php?tab=products">+ New Product</a><?php endif; ?>
                    </div>

                    <form method="post" enctype="multipart/form-data" id="productForm">
                        <input type="hidden" name="csrf" value="<?=csrf_token()?>">
                        <input type="hidden" name="action" value="product_save">
                        <input type="hidden" name="id" value="<?= (int)($editProduct['id'] ?? 0) ?>">
                        <input type="hidden" name="existing_image" value="<?=e($editProduct['image'] ?? 'assets/images/product-placeholder.svg')?>">

                        <div class="two">
                            <div>
                                <label>Product Name *</label>
                                <input name="name" required value="<?=e($editProduct['name'] ?? '')?>" placeholder="Example: Arduino UNO R3">
                                <label>Category *</label>
                                <select name="category_id" required>
                                    <option value="">Select category</option>
                                    <?php $c2=$conn->query('SELECT * FROM categories ORDER BY name'); while($c=$c2->fetch_assoc()): ?>
                                        <option value="<?=$c['id']?>" <?=((int)($editProduct['category_id'] ?? 0)===(int)$c['id'])?'selected':''?>><?=e($c['name'])?></option>
                                    <?php endwhile; ?>
                                </select>
                                <div class="two compact-two">
                                    <div><label>Price *</label><input type="number" min="0" step="0.01" name="price" required value="<?=e($editProduct['price'] ?? '')?>"></div>
                                    <div><label>Old Price</label><input type="number" min="0" step="0.01" name="old_price" value="<?=e($editProduct['old_price'] ?? '')?>"></div>
                                </div>
                                <label>Stock *</label>
                                <input type="number" min="0" name="stock" required value="<?=e($editProduct['stock'] ?? '0')?>">
                            </div>
                            <div>
                                <label>Product Image</label>
                                <div class="upload-drop" id="uploadDrop">
                                    <input type="file" id="productImage" name="product_image" accept="image/jpeg,image/png,image/webp,image/gif">
                                    <div class="upload-icon">🖼️</div>
                                    <strong>Choose product image</strong>
                                    <span>JPG, PNG, WEBP or GIF · Max 5MB</span>
                                    <small id="fileName">No file selected</small>
                                </div>
                                <div class="image-preview-wrap">
                                    <img id="imagePreview" class="image-preview" src="../<?=e($editProduct['image'] ?? 'assets/images/product-placeholder.svg')?>" alt="Product preview">
                                </div>
                                <label>Description</label>
                                <textarea name="description" placeholder="Describe the product, features and usage..."><?=e($editProduct['description'] ?? '')?></textarea>
                            </div>
                        </div>
                        <button class="btn" type="submit" style="margin-top:18px"><?= $editProduct ? 'Save Product Changes' : 'Add Product' ?></button>
                    </form>
                </div>

                <div class="form-box" style="margin-top:25px">
                    <div class="section-head"><div><h2>Product Catalog</h2><p class="muted"><?= $stats['products'] ?> products in your store</p></div></div>
                    <div class="table-wrap"><table class="table product-table" id="productsTable"><tr><th>Image</th><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Actions</th></tr>
                    <?php while($p=$products->fetch_assoc()): ?>
                        <tr data-name="<?=e(strtolower($p['name']))?>">
                            <td><img class="table-product-img" src="../<?=e($p['image'])?>" alt="<?=e($p['name'])?>"></td>
                            <td><strong><?=e($p['name'])?></strong><br><span class="mini">ID #<?=$p['id']?></span></td>
                            <td><?=e($p['category'] ?? '-')?></td>
                            <td>Rs. <?=number_format($p['price'],2)?></td>
                            <td><span class="stock-pill <?=((int)$p['stock']<=5?'low':'')?>"><?=intval($p['stock'])?> <?=((int)$p['stock']===1?'unit':'units')?></span></td>
                            <td><div class="row-actions"><a class="btn light" href="index.php?tab=products&edit=<?=$p['id']?>">Edit</a><a href="../product.php?id=<?=$p['id']?>" target="_blank">View</a><form method="post" onsubmit="return confirm('Delete this product?')"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="product_delete"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="delete-btn" type="submit">Delete</button></form></div></td>
                        </tr>
                    <?php endwhile; ?></table></div>
                </div>

            <?php elseif($tab==='categories'): ?>
                <div class="form-box"><h2>Add Category</h2><form method="post" class="inline-form"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="category_save"><input name="name" placeholder="Category name" required><button class="btn">Add Category</button></form></div>
                <div class="form-box" style="margin-top:20px"><h2>Categories</h2><div class="table-wrap"><table class="table"><tr><th>ID</th><th>Name</th><th>Action</th></tr><?php while($c=$cats->fetch_assoc()): ?><tr><td><?=$c['id']?></td><td><?=e($c['name'])?></td><td><form method="post" onsubmit="return confirm('Delete this category?')"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="category_delete"><input type="hidden" name="id" value="<?=$c['id']?>"><button class="delete-btn" type="submit">Delete</button></form></td></tr><?php endwhile; ?></table></div></div>
            <?php endif; ?>
        </div>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('productImage');
    const preview = document.getElementById('imagePreview');
    const fileName = document.getElementById('fileName');
    const drop = document.getElementById('uploadDrop');

    function showFile(file) {
        if (!file) return;
        if (!file.type.startsWith('image/')) { alert('Please choose an image file.'); return; }
        if (file.size > 5 * 1024 * 1024) { alert('Maximum image size is 5MB.'); return; }
        fileName.textContent = file.name;
        preview.src = URL.createObjectURL(file);
        drop.classList.add('has-file');
    }
    if (input) input.addEventListener('change', function(){ showFile(this.files[0]); });
    if (drop) {
        ['dragenter','dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('dragover'); }));
        ['dragleave','drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('dragover'); }));
        drop.addEventListener('drop', e => { const file=e.dataTransfer.files[0]; if(file){ try{ const dt=new DataTransfer(); dt.items.add(file); input.files=dt.files; }catch(err){} showFile(file); } });
    }

    // Order status filter chips
    const chipBar = document.getElementById('statusFilters');
    const ordersTable = document.getElementById('ordersTable');
    if (chipBar && ordersTable) {
        chipBar.addEventListener('click', function (e) {
            const chip = e.target.closest('.chip');
            if (!chip) return;
            chipBar.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            const status = chip.dataset.status;
            ordersTable.querySelectorAll('tr[data-status]').forEach(row => {
                row.style.display = (status === 'all' || row.dataset.status === status) ? '' : 'none';
            });
        });
    }

    // Live table search (orders + products), reused via one input per page
    const search = document.getElementById('tableSearch');
    if (search) {
        search.addEventListener('input', function () {
            const term = this.value.trim().toLowerCase();
            const target = document.getElementById('ordersTable') || document.getElementById('productsTable');
            if (!target) return;
            target.querySelectorAll('tr[data-status], tr[data-name]').forEach(row => {
                const haystack = row.dataset.name || row.textContent.toLowerCase();
                row.style.display = haystack.includes(term) ? '' : 'none';
            });
        });
    }
});
</script>

<style>
/* --- shell layout --- */
.admin-side{display:flex;flex-direction:column;background:radial-gradient(140% 100% at 0% 0%,#1a2333 0%,#0b1120 60%);padding:26px 16px}
.admin-brand{display:flex;align-items:center;gap:9px;font-size:19px;font-weight:900;letter-spacing:.2px;padding:0 8px}
.admin-brand .icon{color:#ff6500}
.admin-brand span{color:#ff6500}
.admin-side>.mini{padding:0 8px;margin:4px 0 22px;color:#6b7280}
.side-nav{display:flex;flex-direction:column;gap:2px}
.side-nav a{display:flex;align-items:center;gap:12px;padding:11px 12px;border-radius:10px;text-decoration:none;color:#9aa4b8;font-weight:700;font-size:14px;position:relative;transition:.18s}
.side-nav a .icon{width:19px;height:19px;flex:none;color:#6b7280;transition:.18s}
.side-nav a:hover{color:#fff;background:#151e30}
.side-nav a:hover .icon{color:#ff6500}
.side-nav a.active{color:#fff;background:rgba(255,101,0,.14)}
.side-nav a.active .icon{color:#ff6500}
.side-nav a.active::before{content:"";position:absolute;left:-16px;top:8px;bottom:8px;width:3px;border-radius:3px;background:#ff6500}
.side-nav a .side-count{margin-left:auto;background:#ff6500;color:#fff;border-radius:99px;padding:1px 7px;font-size:11px;font-weight:800}
.side-divider{height:1px;background:#1f2937;margin:16px 4px}
.admin-logout{color:#f3a99a!important}
.admin-logout .icon{color:#f3a99a!important}

/* --- topbar --- */
.admin-topbar{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:25px;flex-wrap:wrap}
.admin-topbar h1{margin:2px 0 0;font-size:30px}
.admin-actions{display:flex;gap:12px;align-items:center}
.admin-search{display:flex;align-items:center;gap:8px;background:var(--white);border:1px solid var(--line);border-radius:11px;padding:0 12px;height:42px;min-width:220px}
.admin-search .icon{width:16px;height:16px;color:var(--muted);flex:none}
.admin-search input{border:0;padding:0;height:100%;background:transparent}
.admin-search input:focus{outline:none}
.admin-avatar{width:38px;height:38px;border-radius:10px;background:#111827;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;flex:none}
.icon{width:18px;height:18px;stroke-width:1.8;flex:none}

/* --- bento dashboard grid (one anchor card + smaller cards, not a uniform grid) --- */
.bento{display:grid;grid-template-columns:repeat(4,1fr);grid-auto-rows:1fr;gap:16px}
.stat-card{background:var(--white);border:1px solid var(--line);border-radius:16px;padding:20px;box-shadow:0 8px 24px rgba(17,24,39,.04);display:flex;flex-direction:column;gap:2px}
.stat-card strong{font-size:26px;line-height:1.2;margin-top:2px}
.stat-card small{color:var(--muted)}
.stat-icon{color:#ff6500;opacity:.85;margin-bottom:6px}
.stat-card--wide{grid-column:span 2;grid-row:span 2;justify-content:flex-start}
.stat-card--wide strong{font-size:30px}
.stat-card-head{display:flex;justify-content:space-between;align-items:flex-start}
.trend-chart{display:flex;align-items:flex-end;gap:10px;height:120px;margin-top:18px;flex:1}
.trend-bar-wrap{display:flex;flex-direction:column;align-items:center;gap:8px;flex:1;height:100%;justify-content:flex-end}
.trend-bar{width:100%;max-width:26px;height:var(--h);background:linear-gradient(180deg,#ff8a3d,#ff6500);border-radius:6px 6px 2px 2px}
.trend-caption{margin:14px 0 0;font-size:13px}

/* --- welcome banner --- */
.admin-welcome{display:flex;justify-content:space-between;align-items:center;gap:25px;margin-top:20px;background:linear-gradient(135deg,#111827,#1f2937);color:#fff;border:0}
.admin-welcome .muted{color:#d1d5db}
.admin-welcome h2{margin:5px 0}
.admin-welcome .btn .icon{width:14px;height:14px}

/* --- order status filter chips --- */
.filter-chips{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
.chip{border:1px solid var(--line);background:var(--white);color:var(--muted);padding:7px 14px;border-radius:99px;font-weight:700;font-size:13px;cursor:pointer;transition:.15s}
.chip:hover{border-color:#ff6500;color:#ff6500}
.chip.active{background:#111827;border-color:#111827;color:#fff}

.status-form{display:flex;gap:7px;min-width:220px}
.status-form select{min-width:125px}
.table-action{color:#ff6500;font-weight:800}
.upload-drop{min-height:205px;border:2px dashed #cbd5e1;border-radius:18px;background:#f8fafc;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:25px;cursor:pointer;position:relative;transition:.25s}
.upload-drop:hover,.upload-drop.dragover,.upload-drop.has-file{border-color:#ff6500;background:#fff7ed}
.upload-drop input{position:absolute;inset:0;opacity:0;cursor:pointer}
.upload-icon{font-size:35px;margin-bottom:8px}
.upload-drop strong{font-size:17px}
.upload-drop span,.upload-drop small{display:block;color:#6b7280;margin-top:5px}
.image-preview-wrap{margin-top:12px;border:1px solid #e5e7eb;border-radius:14px;padding:8px;background:#fff}
.image-preview{height:150px;width:100%;object-fit:contain;border-radius:10px}
.compact-two{gap:12px}
.table-product-img{width:65px;height:65px;object-fit:contain;border-radius:12px;background:#f8fafc;border:1px solid #e5e7eb;padding:5px}
.stock-pill{display:inline-flex;padding:5px 9px;border-radius:99px;background:#dcfce7;color:#166534;font-weight:800;font-size:12px}
.stock-pill.low{background:#fee2e2;color:#991b1b}
.row-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.delete-btn{border:0;background:transparent;color:#dc2626;cursor:pointer;font-weight:800}
.inline-form{display:flex;gap:10px}
.inline-form input{flex:1}
.admin-side .mini{color:#9ca3af}

/* --- dark mode --- */
html.dark-mode .admin-side{background:radial-gradient(140% 100% at 0% 0%,#0f172a 0%,#05070d 60%)}
html.dark-mode .stat-card,
html.dark-mode .admin-search{background:#111827;border-color:#374151;color:var(--ink)}
html.dark-mode .chip{background:#111827;border-color:#374151;color:#d1d5db}
html.dark-mode .chip.active{background:#ff6500;border-color:#ff6500;color:#fff}

@media(max-width:900px){.bento{grid-template-columns:repeat(2,1fr)}.stat-card--wide{grid-column:span 2;grid-row:auto}}
@media(max-width:800px){.admin-topbar{align-items:flex-start;flex-direction:column}.admin-actions{width:100%;flex-wrap:wrap}.admin-search{flex:1}.admin-welcome{flex-direction:column;align-items:flex-start}.status-form{flex-direction:column;min-width:140px}.inline-form{flex-direction:column}}
@media(max-width:560px){.bento{grid-template-columns:1fr}.stat-card--wide{grid-column:span 1}}
</style>

</body></html>
