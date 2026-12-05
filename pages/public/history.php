<?php
require_once __DIR__ . '/../../includes/functions.php';

// Protection : réservé aux clients connectés
require_role(ROLE_CUSTOMER);

$current_customer_id = current_customer_id($pdo);

$orderPlaced = isset($_GET['placed']);
$orderError  = '';

// 2. Traitement du formulaire de commande (POST depuis shipping.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $current_customer_id > 0) {
    verify_csrf();

    $firstName      = trim((string) ($_POST['first_name']      ?? ''));
    $lastName       = trim((string) ($_POST['last_name']       ?? ''));
    $address        = trim((string) ($_POST['address']         ?? ''));
    $city           = trim((string) ($_POST['city']            ?? ''));
    $postalCode     = trim((string) ($_POST['postal_code']     ?? ''));
    $deliveryMethod = (string) ($_POST['delivery_method'] ?? '');

    // Le panier vient du navigateur (localStorage) : on n'en garde que des paires
    // (id produit, quantité) validées. Prix, stock et existence sont vérifiés en base.
    $cartItems = json_decode((string) ($_POST['cart_items'] ?? '[]'), true);
    $quantities = [];
    if (is_array($cartItems)) {
        foreach ($cartItems as $item) {
            $pid = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
            if ($pid && $qty) {
                $quantities[$pid] = min(100, ($quantities[$pid] ?? 0) + $qty);
            }
        }
    }

    if ($firstName === '' || $lastName === '' || $address === '' || $city === '' || $postalCode === '') {
        $orderError = 'Please fill in all shipping fields.';
    } elseif (mb_strlen($firstName) > 50 || mb_strlen($lastName) > 50 || mb_strlen($address) > 255
           || mb_strlen($city) > 100 || mb_strlen($postalCode) > 20) {
        $orderError = 'One of the shipping fields is too long.';
    } elseif (!in_array($deliveryMethod, ['Express Courier', 'Standard Editorial'], true)) {
        $orderError = 'Please choose a valid delivery method.';
    } elseif (empty($quantities) || count($quantities) > 50) {
        $orderError = 'Your cart is empty or invalid.';
    } else {
        try {
            $pdo->beginTransaction();

            // Verrouille les lignes produits pour que deux commandes simultanées ne vendent pas le même stock
            $placeholders = implode(',', array_fill(0, count($quantities), '?'));
            $stmt = $pdo->prepare("SELECT id_product, quantity_product FROM products
                                   WHERE id_product IN ($placeholders) FOR UPDATE");
            $stmt->execute(array_keys($quantities));
            $stock = array_column($stmt->fetchAll(), 'quantity_product', 'id_product');

            foreach ($quantities as $pid => $qty) {
                if (!isset($stock[$pid])) {
                    throw new RuntimeException('A product in your cart no longer exists.');
                }
                if ((int) $stock[$pid] < $qty) {
                    throw new RuntimeException('Not enough stock for one of the products in your cart.');
                }
            }

            $pdo->prepare("INSERT INTO orders
                              (id_customer, first_name, last_name, address, city,
                               postal_code, delivery_method, order_status, date_order)
                            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', NOW())")
                ->execute([$current_customer_id, $firstName, $lastName,
                           $address, $city, $postalCode, $deliveryMethod]);
            $new_order_id = (int) $pdo->lastInsertId();

            $item_stmt  = $pdo->prepare("INSERT INTO orders_items (id_order, id_product, quantity_order_items) VALUES (?, ?, ?)");
            $stock_stmt = $pdo->prepare("UPDATE products SET quantity_product = quantity_product - ? WHERE id_product = ?");
            foreach ($quantities as $pid => $qty) {
                $item_stmt->execute([$new_order_id, $pid, $qty]);
                $stock_stmt->execute([$qty, $pid]);
            }

            $pdo->commit();

            // Post/Redirect/Get : un rafraîchissement de la page ne recrée pas la commande
            redirect('pages/public/history.php?placed=1');

        } catch (RuntimeException $e) {
            $pdo->rollBack();
            $orderError = $e->getMessage();
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log($e->getMessage());
            $orderError = 'We could not place your order. Please try again.';
        }
    }
}

// 3. Récupérer toutes les commandes du client
$orders = [];
if ($current_customer_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id_customer = ? ORDER BY date_order DESC");
    $stmt->execute([$current_customer_id]);
    $orders = $stmt->fetchAll();
}

// Header
$header      = 'customer-nav';
$headerTitle = 'Order History';
require_once __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/history.css">
<style>
  details > summary { list-style: none; }
  details > summary::-webkit-details-marker { display: none; }
  .details-box {
    margin-top: 15px; padding: 15px;
    background: #f8f9fa; border-radius: 8px;
    font-size: 1.4rem; text-align: left;
  }
  .order-card__content {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px;
  }
  .order-items-preview { display: flex; gap: 15px; }
  .order-actions { margin-left: auto; }
</style>

<?php if ($orderPlaced): ?>
<script>
  // Vider le localStorage après confirmation de commande
  localStorage.removeItem('gaamCart');
  localStorage.removeItem('gaamShipping');
</script>
<?php endif; ?>

<main class="container u-margin-top-med">
  <header class="history-header">
    <h1 class="heading-primary">Order History</h1>
    <p class="sub-heading">View and manage your previous collections.</p>
  </header>

  <?php if ($orderError): ?>
    <div class="details-box" style="color: #c62828; margin-bottom: 20px;">
      <?= e($orderError) ?> <a href="<?= BASE_URL ?>pages/public/cart.php">Back to cart</a>
    </div>
  <?php elseif ($orderPlaced): ?>
    <div class="details-box" style="color: #2e7d32; margin-bottom: 20px;">
      Thank you! Your order has been placed.
    </div>
  <?php endif; ?>

  <section class="orders-list">

    <?php if (!empty($orders)): ?>
      <?php foreach ($orders as $order): ?>

        <div class="order-card">
          <div class="order-card__header">
            <div class="order-info">
              <span class="order-label">ORDER PLACED</span>
              <span class="order-value"><?= date("F j, Y", strtotime($order['date_order'])) ?></span>
            </div>
            <div class="order-info">
              <span class="order-label">ORDER #</span>
              <span class="order-value">GS-<?= (int)$order['id_order'] ?></span>
            </div>
            <div class="order-info">
              <span class="order-label">TOTAL</span>
              <span class="order-value">--</span>
            </div>
            <div class="order-status status--<?= strtolower(e($order['order_status'])) ?>">
              <?= ucfirst(e($order['order_status'])) ?>
            </div>
          </div>

          <div class="order-card__content">
            <div class="order-items-preview">
              <?php
                $item_stmt = $pdo->prepare("SELECT p.product_image, p.name_product
                              FROM orders_items oi
                              JOIN products p ON oi.id_product = p.id_product
                              WHERE oi.id_order = ?");
                $item_stmt->execute([$order['id_order']]);
                $items = $item_stmt->fetchAll();
                if (!empty($items)) {
                    foreach ($items as $item) {
                        echo '<img src="' . BASE_URL . 'assets/images/products/'
                           . e($item['product_image'])
                           . '" alt="' . e($item['name_product'])
                           . '" class="order-thumb"'
                           . ' onerror="if(!this.dataset.e){this.dataset.e=1;this.style.display=\'none\';}"'
                           . '>';
                    }
                } else {
                    echo '<span style="font-size:1.2rem;color:#777;">No images available</span>';
                }
              ?>
            </div>

            <div class="order-actions">
              <details>
                <summary class="btn-secondary" style="cursor:pointer;">View Details</summary>
                <div class="details-box">
                  <h4 style="margin-bottom:8px;color:#1a237e;">Shipping Information</h4>
                  <p><strong>Recipient:</strong> <?= e($order['first_name'] . ' ' . $order['last_name']) ?></p>
                  <p><strong>Address:</strong> <?= e($order['address'] . ', ' . $order['city'] . ' ' . $order['postal_code']) ?></p>
                  <hr style="margin:12px 0;border:0;border-top:1px solid #ddd;">
                  <p><strong>Delivery Method:</strong> <?= e($order['delivery_method']) ?></p>
                </div>
              </details>
            </div>
          </div>
        </div>

      <?php endforeach; ?>
    <?php else: ?>
      <div style="padding:40px;text-align:center;font-size:1.6rem;">
        <p>You haven't placed any orders yet.</p>
      </div>
    <?php endif; ?>

  </section>
</main>

<footer class="footer">
  <div class="footer__content container">
    <div class="footer__brand">
      <h2 class="footer__logo">GAAM Shop</h2>
      <p class="footer__description">
        Elevating living spaces through a meticulously curated collection of modernist
        furniture and fine architectural details in the GAAM shop.
      </p>
    </div>
    <ul class="footer__links">
      <li><a href="#" class="footer__link">Shipping</a></li>
      <li><a href="#" class="footer__link">Returns</a></li>
      <li><a href="#" class="footer__link">Privacy</a></li>
      <li><a href="#" class="footer__link">Bespoke Service</a></li>
    </ul>
  </div>
  <div class="footer__bottom container">
    <p class="footer__copyright">&copy; 2026 THE GAAM Shop</p>
  </div>
</footer>
</body>
</html>