<?php
require_once 'backend/config/database.php';
$pageTitle = 'Shop | RoboShack';
$base = '';

// ---- Read filter inputs ----
$s        = trim($_GET['search'] ?? '');
$cat      = (int)($_GET['category'] ?? 0);
$minPrice = ($_GET['min_price'] ?? '') !== '' ? (float)$_GET['min_price'] : null;
$maxPrice = ($_GET['max_price'] ?? '') !== '' ? (float)$_GET['max_price'] : null;
$inStock  = isset($_GET['in_stock']) && $_GET['in_stock'] == '1';
$sort     = $_GET['sort'] ?? 'newest';

$allowedSorts = [
    'newest'     => 'p.id DESC',
    'price_asc'  => 'p.price ASC',
    'price_desc' => 'p.price DESC',
    'name_asc'   => 'p.name ASC',
];
$orderBy = $allowedSorts[$sort] ?? $allowedSorts['newest'];

$cats = $conn->query('SELECT * FROM categories ORDER BY name');

// ---- Build query dynamically ----
$where  = [];
$params = [];
$types  = '';

if ($s !== '') {
    $where[] = '(p.name LIKE ? OR p.description LIKE ?)';
    $q = "%$s%";
    $params[] = $q; $params[] = $q; $types .= 'ss';
}
if ($cat) {
    $where[] = 'p.category_id = ?';
    $params[] = $cat; $types .= 'i';
}
if ($minPrice !== null) {
    $where[] = 'p.price >= ?';
    $params[] = $minPrice; $types .= 'd';
}
if ($maxPrice !== null) {
    $where[] = 'p.price <= ?';
    $params[] = $maxPrice; $types .= 'd';
}
if ($inStock) {
    $where[] = 'p.stock > 0';
}

$sql = 'SELECT p.* FROM products p';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY ' . $orderBy;

if ($params) {
    $st = $conn->prepare($sql);
    $st->bind_param($types, ...$params);
    $st->execute();
    $products = $st->get_result();
} else {
    $products = $conn->query($sql);
}

// Helper to rebuild query string while dropping/overriding one param (used for chips + pagination-free links)
function qs_with($overrides = []) {
    $q = array_merge($_GET, $overrides);
    foreach ($q as $k => $v) {
        if ($v === '' || $v === null) unset($q[$k]);
    }
    return 'shop.php' . ($q ? ('?' . http_build_query($q)) : '');
}

include 'includes/header.php';
?>
<div class="container section">
    <div class="section-head">
        <div>
            <h1>Shop</h1>
            <p class="muted">Find components for your next build.</p>
        </div>
    </div>

    <div class="shop-layout">
        <!-- Filter sidebar -->
        <aside class="filter-box">
            <form method="get" action="shop.php" id="filter-form">
                <?php if ($s !== ''): ?>
                    <input type="hidden" name="search" value="<?= e($s) ?>">
                <?php endif; ?>

                <div class="filter-group">
                    <h3>Category</h3>
                    <div class="filter-options">
                        <label class="filter-radio">
                            <input type="radio" name="category" value="0" <?= $cat === 0 ? 'checked' : '' ?> onchange="this.form.submit()">
                            <span>All categories</span>
                        </label>
                        <?php $cats->data_seek(0); while ($c = $cats->fetch_assoc()): ?>
                            <label class="filter-radio">
                                <input type="radio" name="category" value="<?= (int)$c['id'] ?>" <?= $cat === (int)$c['id'] ? 'checked' : '' ?> onchange="this.form.submit()">
                                <span><?= e($c['name']) ?></span>
                            </label>
                        <?php endwhile; ?>
                    </div>
                </div>

                <div class="filter-group">
                    <h3>Price range (Rs.)</h3>
                    <div class="price-range">
                        <input type="number" name="min_price" placeholder="Min" min="0" step="1" value="<?= $minPrice !== null ? e($minPrice) : '' ?>">
                        <span>–</span>
                        <input type="number" name="max_price" placeholder="Max" min="0" step="1" value="<?= $maxPrice !== null ? e($maxPrice) : '' ?>">
                    </div>
                </div>

                <div class="filter-group">
                    <h3>Availability</h3>
                    <label class="filter-radio">
                        <input type="checkbox" name="in_stock" value="1" <?= $inStock ? 'checked' : '' ?>>
                        <span>In stock only</span>
                    </label>
                </div>

                <div class="filter-actions">
                    <button type="submit" class="btn">Apply Filters</button>
                    <a class="btn light" href="shop.php">Reset</a>
                </div>
            </form>
        </aside>

        <!-- Products -->
        <div class="shop-results">
            <div class="sort-bar">
                <span class="mini"><?= $products->num_rows ?> product<?= $products->num_rows === 1 ? '' : 's' ?> found</span>
                <form method="get" action="shop.php" class="sort-form">
                    <?php foreach (['search' => $s, 'category' => $cat ?: '', 'min_price' => $minPrice, 'max_price' => $maxPrice, 'in_stock' => $inStock ? 1 : ''] as $k => $v): ?>
                        <?php if ($v !== '' && $v !== null): ?>
                            <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <label class="mini" for="sort-select">Sort by</label>
                    <select name="sort" id="sort-select" onchange="this.form.submit()">
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
                        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                        <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Name: A to Z</option>
                    </select>
                </form>
            </div>

            <?php if (!$products->num_rows): ?>
                <div class="empty">
                    <h2>No products found</h2>
                    <p>Try adjusting your filters or search.</p>
                </div>
            <?php else: ?>
                <div class="grid">
                    <?php while ($p = $products->fetch_assoc()): ?>
                        <article class="card">
                            <a href="product.php?id=<?= $p['id'] ?>"><img src="<?= e($p['image']) ?>" alt="<?= e($p['name']) ?>"></a>
                            <div class="card-body">
                                <h3><?= e($p['name']) ?></h3>
                                <p class="muted"><?= e(mb_strimwidth($p['description'], 0, 100, '...')) ?></p>
                                <div class="price">Rs. <?= number_format($p['price'], 2) ?>
                                    <?php if ($p['old_price']): ?><span class="old">Rs. <?= number_format($p['old_price'], 2) ?></span><?php endif; ?>
                                </div>
                                <p class="mini"><?= intval($p['stock']) ?> in stock</p>
                                <a class="btn" href="product.php?id=<?= $p['id'] ?>">View Details</a>
                            </div>
                        </article>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php include 'includes/footer.php'; ?>
