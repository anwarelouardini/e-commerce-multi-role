<?php


require_once __DIR__ . '/../../includes/functions.php';

// Récupérer le produit
$id   = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare("
    SELECT p.id_product, p.name_product, p.description_product,
           p.price, p.product_image, p.quantity_product,
           c.name_categorie, c.id_categorie
    FROM products p
    JOIN categories c ON c.id_categorie = p.id_categorie
    WHERE p.id_product = :id
    LIMIT 1
");
$stmt->execute([':id' => $id]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    header('Location: ' . BASE_URL . 'pages/public/product-catalog.php');
    exit;
}

// Produits similaires
$stmt2 = $pdo->prepare("
    SELECT id_product, name_product, price, product_image
    FROM products
    WHERE id_categorie = :cat AND id_product != :id
    LIMIT 3
");
$stmt2->execute([':cat' => $product['id_categorie'], ':id' => $id]);
$related = $stmt2->fetchAll(PDO::FETCH_ASSOC);

$headerTitle = 'GAAM — ' . $product['name_product'];
$header      = 'customer-nav';
$backLink    = BASE_URL . 'pages/public/product-catalog.php';

// Image URL
$isUrl   = str_starts_with($product['product_image'] ?? '', 'http');
$imgMain = $isUrl ? $product['product_image']
                  : BASE_URL . 'assets/images/products/' . $product['product_image'];

include __DIR__ . '/../../includes/header-public.php';
?>

<main class="gaam-detail-page">

    <!-- Breadcrumb -->
    <nav class="gaam-breadcrumb" aria-label="Breadcrumb">
        <a href="<?= BASE_URL ?>pages/public/home.php">Home</a>
        <i class="fa-solid fa-chevron-right"></i>
        <a href="<?= BASE_URL ?>pages/public/product-catalog.php">Catalog</a>
        <i class="fa-solid fa-chevron-right"></i>
        <span><?= e($product['name_product']) ?></span>
    </nav>

    <!-- Product Layout -->
    <div class="gaam-detail-layout">

        <!-- Product Image -->
        <div class="gaam-detail-gallery">
            <div class="gaam-detail-gallery__main">
                <img id="mainProductImg"
                     src="<?= e($imgMain) ?>"
                     alt="<?= e($product['name_product']) ?>"
                     loading="eager" />
                <?php if ($product['quantity_product'] <= 0): ?>
                <div class="gaam-detail-gallery__badge gaam-detail-gallery__badge--oos">Out of Stock</div>
                <?php elseif ($product['quantity_product'] <= 5): ?>
                <div class="gaam-detail-gallery__badge gaam-detail-gallery__badge--low">Only <?= (int)$product['quantity_product'] ?> left</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Product Info -->
        <div class="gaam-detail-info">
            <p class="gaam-detail-info__category"><?= e($product['name_categorie']) ?></p>
            <h1 class="gaam-detail-info__name"><?= e($product['name_product']) ?></h1>
            <div class="gaam-detail-info__price-wrap">
                <span class="gaam-detail-info__price">$<?= number_format($product['price'], 2) ?></span>
            </div>

            <?php if ($product['description_product']): ?>
            <p class="gaam-detail-info__desc"><?= e($product['description_product']) ?></p>
            <?php endif; ?>

            <!-- Selectors -->
            <div class="gaam-detail-selectors">
                <p class="gaam-selector-label">Select Finish</p>
                <div class="gaam-finish-options">
                    <button class="gaam-finish-dot gaam-finish-dot--navy gaam-finish-dot--active" data-color="Navy" aria-label="Navy finish"></button>
                    <button class="gaam-finish-dot gaam-finish-dot--silver" data-color="Silver" aria-label="Silver finish"></button>
                    <button class="gaam-finish-dot gaam-finish-dot--gold" data-color="Gold" aria-label="Gold finish"></button>
                </div>

                <p class="gaam-selector-label">Size</p>
                <div class="gaam-size-options">
                    <button class="gaam-size-btn gaam-size-btn--active">S</button>
                    <button class="gaam-size-btn">M</button>
                    <button class="gaam-size-btn">L</button>
                    <button class="gaam-size-btn">XL</button>
                </div>

                <p class="gaam-selector-label">Quantity</p>
                <div class="gaam-qty-wrap">
                    <button class="gaam-qty-btn" id="qtyMinus" aria-label="Decrease">−</button>
                    <input type="number" id="qtyInput" class="gaam-qty-input" value="1" min="1"
                           max="<?= max(1, (int)$product['quantity_product']) ?>">
                    <button class="gaam-qty-btn" id="qtyPlus" aria-label="Increase">+</button>
                </div>
            </div>

            <!-- CTA Buttons -->
            <div class="gaam-detail-cta">
                <?php if ($product['quantity_product'] > 0): ?>
                <button id="addToCartBtn" class="gaam-btn gaam-btn--primary gaam-btn--lg gaam-btn--full">
                    <i class="fa-solid fa-bag-shopping"></i> Add to Cart
                </button>
                <a id="buyNowBtn" href="<?= BASE_URL ?>pages/public/shipping.php" class="gaam-btn gaam-btn--dark gaam-btn--lg gaam-btn--full">
                    Buy Now — $<?= number_format($product['price'], 2) ?>
                </a>
                <?php else: ?>
                <button class="gaam-btn gaam-btn--disabled gaam-btn--lg gaam-btn--full" disabled>
                    Out of Stock
                </button>
                <?php endif; ?>
            </div>

            <!-- Feature cards -->
            <div class="gaam-feature-row">
                <div class="gaam-feature-card">
                    <i class="fa-solid fa-shield-halved"></i>
                    <div>
                        <strong>Quality</strong>
                        <span>Certified craftsmanship</span>
                    </div>
                </div>
                <div class="gaam-feature-card">
                    <i class="fa-solid fa-truck"></i>
                    <div>
                        <strong>Free Shipping</strong>
                        <span>On orders over $200</span>
                    </div>
                </div>
                <div class="gaam-feature-card">
                    <i class="fa-solid fa-rotate-left"></i>
                    <div>
                        <strong>Easy Returns</strong>
                        <span>30-day return policy</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Related Products -->
    <?php if (!empty($related)): ?>
    <section class="gaam-related">
        <div class="gaam-container">
            <div class="gaam-section__header">
                <h2 class="gaam-section__title">You May Also Like</h2>
                <a href="<?= BASE_URL ?>pages/public/product-catalog.php?category=<?= (int)$product['id_categorie'] ?>"
                   class="gaam-see-all">See All &rsaquo;</a>
            </div>
            <div class="gaam-product-list">
                <?php foreach ($related as $r):
                    $rIsUrl = str_starts_with($r['product_image'] ?? '', 'http');
                    $rImg   = $rIsUrl ? $r['product_image']
                                     : BASE_URL . 'assets/images/products/' . $r['product_image'];
                ?>
                <div class="gaam-product-card">
                    <a href="<?= BASE_URL ?>pages/public/product-detail.php?id=<?= (int)$r['id_product'] ?>"
                       class="gaam-product-card__img-wrap">
                        <img src="<?= e($rImg) ?>" alt="<?= e($r['name_product']) ?>" loading="lazy" />
                        <div class="gaam-product-card__overlay">
                            <span class="gaam-product-card__view">View Product</span>
                        </div>
                    </a>
                    <div class="gaam-product-card__body">
                        <div class="gaam-product-card__row">
                            <h3 class="gaam-product-card__name"><?= e($r['name_product']) ?></h3>
                            <span class="gaam-product-card__price">$<?= number_format($r['price'], 0) ?></span>
                        </div>
                        <a href="<?= BASE_URL ?>pages/public/product-detail.php?id=<?= (int)$r['id_product'] ?>"
                           class="gaam-product-card__cta">
                            <i class="fa-solid fa-bag-shopping"></i> View
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

</main>

<!-- Footer public -->
<footer class="gaam-footer">
    <div class="gaam-container gaam-footer__inner">
        <div class="gaam-footer__brand">
            <h2 class="gaam-footer__logo">GAAM</h2>
            <p class="gaam-footer__tagline">Architectural Integrity. Timeless Modernity.</p>
        </div>
        <div class="gaam-footer__cols">
            <div class="gaam-footer__col">
                <h4>Navigation</h4>
                <ul>
                    <li><a href="<?= BASE_URL ?>pages/public/home.php">Home</a></li>
                    <li><a href="<?= BASE_URL ?>pages/public/product-catalog.php">Catalog</a></li>
                </ul>
            </div>
        </div>
    </div>
    <div class="gaam-footer__bottom">
        <p>&copy; <?= date('Y') ?> GAAM. All rights reserved.</p>
    </div>
</footer>

<script>
(function () {
    // Quantity selector
    const minus = document.getElementById('qtyMinus');
    const plus  = document.getElementById('qtyPlus');
    const input = document.getElementById('qtyInput');

    minus?.addEventListener('click', () => {
        const v = parseInt(input.value);
        if (v > 1) input.value = v - 1;
    });
    plus?.addEventListener('click', () => {
        const max = parseInt(input.max);
        const v   = parseInt(input.value);
        if (v < max) input.value = v + 1;
    });

    // Finish dot selector
    document.querySelectorAll('.gaam-finish-dot').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.gaam-finish-dot').forEach(b => b.classList.remove('gaam-finish-dot--active'));
            btn.classList.add('gaam-finish-dot--active');
        });
    });

    // Size selector 
    document.querySelectorAll('.gaam-size-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.gaam-size-btn').forEach(b => b.classList.remove('gaam-size-btn--active'));
            btn.classList.add('gaam-size-btn--active');
        });
    });

    // Cart helpers
    const STORAGE_KEY = 'gaamCart';

    function loadCart() {
        try { return JSON.parse(localStorage.getItem(STORAGE_KEY)) || []; }
        catch { return []; }
    }

    function saveCart(cart) {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
    }

    function buildItem(qty) {
        return {
            id:       <?= (int)$product['id_product'] ?>,
            title:    <?= json_encode($product['name_product'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
            subtitle: <?= json_encode($product['name_categorie'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
            price:    <?= (float)$product['price'] ?>,
            image:    <?= json_encode($imgMain, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
            quantity: qty
        };
    }

    function addToCart(qty) {
        const cart  = loadCart();
        const found = cart.find(i => i.id === <?= (int)$product['id_product'] ?>);
        if (found) {
            found.quantity += qty;
        } else {
            cart.push(buildItem(qty));
        }
        saveCart(cart);
    }

    // Add to Cart button 
    document.getElementById('addToCartBtn')?.addEventListener('click', () => {
        const qty = parseInt(input.value) || 1;
        addToCart(qty);
        window.location.href = '<?= BASE_URL ?>pages/public/cart.php';
    });

    // Buy Now button
    document.getElementById('buyNowBtn')?.addEventListener('click', (e) => {
        e.preventDefault();
        const qty = parseInt(input.value) || 1;
        addToCart(qty);
        window.location.href = '<?= BASE_URL ?>pages/public/shipping.php';
    });

})();
</script>