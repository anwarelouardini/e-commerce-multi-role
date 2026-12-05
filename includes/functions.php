<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

// Chaque page inclut ce fichier : on y démarre la session sécurisée et on envoie les en-têtes de sécurité.
start_secure_session();
send_security_headers();

/** URL d'une image produit : soit une URL complète (données de démo), soit un fichier uploadé. */
function product_image_url(?string $image): string {
    $image = (string) $image;
    if (preg_match('#^https?://#i', $image)) {
        return $image;
    }
    return BASE_URL . 'assets/images/products/' . rawurlencode(basename($image));
}

/** Échappe une valeur pour l'afficher dans du HTML (texte ou attribut). */
function e($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function getUsers($pdo): ?array {
    $statement = $pdo->prepare('SELECT users.id_user, users.username, users.lastname, users.email, users.phone_number, users.status, users.profile_image, roles.role_name FROM users JOIN roles ON `users`.`id_role` = `roles`.`id_role`');
    $statement->execute();

    $results = $statement->fetchAll(PDO::FETCH_ASSOC);
    return $results;
}

function getRoleClass(string $role): string {
    return match($role) {
        'customer' => 'red',
        'admin' => 'blue',
        default => 'grey'
    };
}

function getStatusClass(string $status): string {
    return match($status) {
        'active' => 'active',
        'pending' => 'pending',
        default => 'inactive'
    };
}

function getSellerStatusClass(string $status): string {
    return match($status) {
        'active' => 'green',
        'inactive' => 'red',
        default => 'grey'
    };
}

function getOrdersStatusClass(string $status): string {
    return match($status) {
        'pending' => 'yellow',
        'shipped' => 'blue',
        'processing' => 'brown',
        'delivered' => 'green',
        'cancelled' => 'red',
        default => 'grey'
    };
}

function getUserById($pdo, $id) {
    $statement = $pdo->prepare('SELECT users.username, users.lastname, users.email, users.password, users.profile_image, users.created_at, users.bio, roles.role_name FROM users JOIN roles ON users.id_role = roles.id_role WHERE users.id_user=:id');
    $statement->bindValue(':id', $id);
    
    $statement->execute();
    $result = $statement->fetch();

    return $result;
}

/** Supprime un utilisateur (jamais un administrateur). Retourne true si une ligne a été supprimée. */
function deleteUserById($pdo, $id): bool {
    $statement = $pdo->prepare('DELETE FROM users WHERE id_user = :id AND id_role <> :admin');
    $statement->bindValue(':id', (int) $id, PDO::PARAM_INT);
    $statement->bindValue(':admin', ROLE_ADMIN, PDO::PARAM_INT);
    $statement->execute();
    return $statement->rowCount() > 0;
}

function getSellers($pdo) {
    $statement = $pdo->prepare('SELECT users.id_user, users.username, users.lastname, users.status, users.created_at, sellers.store_name, sellers.seller_rating, roles.role_name FROM users JOIN sellers ON users.id_user = sellers.id_user JOIN roles ON roles.id_role = users.id_role');
    $statement->execute();
    $result = $statement->fetchAll(PDO::FETCH_ASSOC);
    
    return $result;
}

/** Change le statut d'un compte vendeur uniquement (pas d'un admin ni d'un client). */
function updateSellerStatus($pdo, $id, $status): bool {
    $statement = $pdo->prepare('UPDATE users SET status = :status WHERE id_user = :id AND id_role = :seller');
    $statement->bindValue(':status', $status);
    $statement->bindValue(':id', (int) $id, PDO::PARAM_INT);
    $statement->bindValue(':seller', ROLE_SELLER, PDO::PARAM_INT);
    $statement->execute();
    return $statement->rowCount() > 0;
}

function getDashboardStats($pdo) {
    $statement = $pdo->prepare("
        SELECT 
            COUNT(*) AS total_users,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_approvals,
            SUM(CASE WHEN MONTH(created_at) = MONTH(NOW()) 
                AND YEAR(created_at) = YEAR(NOW()) THEN 1 ELSE 0 END) AS new_users,
            (SELECT COUNT(*) 
            FROM sellers 
            JOIN users ON sellers.id_user = users.id_user 
            WHERE users.status = 'active') AS active_sellers,
            (SELECT SUM(p.price * oi.quantity_order_items)
            FROM orders_items oi
            JOIN products p ON p.id_product = oi.id_product) AS total_revenue
        FROM users
    ");
    $statement->execute();
    $result = $statement->fetch(PDO::FETCH_ASSOC);
    return $result;
}

function getSellerHealthStatus(int $active, int $totalSellers) {
    $ratio = $active / max($totalSellers, 1) * 100;

    if($ratio < 50) {
        return ['label' => 'At Risk', 'class' => 'red'];
    } else if($ratio >= 50 && $ratio < 80) {
        return ['label' => 'Stable', 'class' => 'grey'];
    } 

    return ['label' => 'Thriving', 'class' => 'green'];
}

function getPendingLevel(int $count): array {
    if($count === 0) {
        return ['label' => 'None', 'class' => 'green'];
    } else if ($count >= 1 && $count <= 5) {
        return ['label' => 'Low', 'class' => 'grey'];
    } else if($count >= 6 && $count <= 10) {
        return ['label'  => 'Medium', 'class' => 'brown'];
    }
    return ['label' => 'High', 'class' => 'red'];
}

function getUserPerDay($pdo) {
    $statement = $pdo->prepare("
        SELECT DATE(created_at) as day, COUNT(*) as count FROM users
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY day ASC
    ");

    $statement->execute();
    $result = $statement->fetchAll(PDO::FETCH_ASSOC);
    
    return $result;
}

function getProductBySeller($pdo, $sellerId) {
    $statement = $pdo->prepare("
        SELECT id_product, name_product, description_product, quantity_product, product_image, price, categories.name_categorie FROM products JOIN categories ON products.id_categorie = categories.id_categorie WHERE id_seller = :id
    ");

    $statement->bindValue(':id', $sellerId);
    $statement->execute();
    $result = $statement->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}

/** Récupère un produit seulement s'il appartient au vendeur donné. */
function getProductForSeller($pdo, $productId, $sellerId) {
    $statement = $pdo->prepare("
        SELECT p.id_product, p.name_product, p.description_product, p.quantity_product,
               p.product_image, p.price, p.id_categorie, c.name_categorie
        FROM products p
        JOIN categories c ON c.id_categorie = p.id_categorie
        WHERE p.id_product = :id AND p.id_seller = :seller
    ");
    $statement->bindValue(':id', (int) $productId, PDO::PARAM_INT);
    $statement->bindValue(':seller', (int) $sellerId, PDO::PARAM_INT);
    $statement->execute();
    return $statement->fetch(PDO::FETCH_ASSOC);
}

/** Supprime un produit seulement s'il appartient au vendeur donné. */
function deleteProduct($pdo, $id, $sellerId): bool {
    $statement = $pdo->prepare("DELETE FROM products WHERE id_product = :id AND id_seller = :seller");
    $statement->bindValue(':id', (int) $id, PDO::PARAM_INT);
    $statement->bindValue(':seller', (int) $sellerId, PDO::PARAM_INT);
    $statement->execute();
    return $statement->rowCount() > 0;
}

function getCategories($pdo) {
    $statement = $pdo->prepare('SELECT * FROM categories');

    $statement->execute();
    $result = $statement->fetchAll(PDO::FETCH_ASSOC
    );
    return $result;
}

function addProduct($pdo, $data) {
    $statement = $pdo->prepare("
        INSERT INTO products (name_product, description_product, quantity_product, product_image, id_seller, id_categorie, price) VALUES
        (:name, :description, :qte, :img, :sellerId, :categorieId, :price)
    ");

    $statement->bindValue(':name', $data['name']);
    $statement->bindValue(':description', $data['description']);
    $statement->bindValue(':qte', $data['quantity']);
    $statement->bindValue(':img', $data['image']);
    $statement->bindValue(':sellerId', $data['seller_id']);
    $statement->bindValue(':categorieId', $data['id_categorie']);
    $statement->bindValue(':price', $data['price']);
    $statement->execute();
}

function updateProduct($pdo, $id, $sellerId, $data) {
    $statement = $pdo->prepare("
        UPDATE products 
        SET name_product = :name, description_product = :description, quantity_product = :qte, product_image = :img, id_categorie = :id_categorie, price = :price
        WHERE id_product = :id AND id_seller = :seller
    ");

    $statement->bindValue(':seller', (int) $sellerId, PDO::PARAM_INT);
    $statement->bindValue(':name', $data['name']);
    $statement->bindValue(':description', $data['description']);
    $statement->bindValue(':qte', $data['quantity']);
    $statement->bindValue(':img', $data['image']);
    $statement->bindValue(':id_categorie', $data['id_categorie']);
    $statement->bindValue(':price', $data['price']);
    $statement->bindValue(':id', $id);
    $statement->execute();
}

function getOrdersBySeller($pdo, $sellerId) {
    $statement = $pdo->prepare("
    SELECT orders.id_order, orders.date_order, orders.order_status, orders_items.quantity_order_items, products.id_product, products.name_product, products.description_product, products.quantity_product, products.product_image, products.price, sellers.id_seller, sellers.store_name, sellers.seller_rating, customer_user.username, customer_user.lastname FROM orders JOIN orders_items ON orders.id_order = orders_items.id_order 
    JOIN products ON orders_items.id_product = products.id_product 
    JOIN sellers ON products.id_seller = sellers.id_seller 
    JOIN customers ON orders.id_customer = customers.id_customer 
    JOIN users AS customer_user ON customers.id_user = customer_user.id_user 
    WHERE sellers.id_seller = :id
    ");

    $statement->bindValue(':id', $sellerId);
    $statement->execute();
    $results = $statement->fetchAll(PDO::FETCH_ASSOC);
    return $results;
}

/** Met à jour le statut d'une commande seulement si elle contient un produit du vendeur. */
function updateOrderStatus($pdo, $id, $status, $sellerId): bool {
    $statement = $pdo->prepare("
        UPDATE orders
        SET order_status = :status
        WHERE id_order = :id
          AND EXISTS (
              SELECT 1 FROM orders_items oi
              JOIN products p ON p.id_product = oi.id_product
              WHERE oi.id_order = orders.id_order AND p.id_seller = :seller
          )
    ");

    $statement->bindValue(':status', $status);
    $statement->bindValue(':id', (int) $id, PDO::PARAM_INT);
    $statement->bindValue(':seller', (int) $sellerId, PDO::PARAM_INT);
    $statement->execute();

    $check = $pdo->prepare("
        SELECT 1 FROM orders_items oi JOIN products p ON p.id_product = oi.id_product
        WHERE oi.id_order = ? AND p.id_seller = ? LIMIT 1
    ");
    $check->execute([(int) $id, (int) $sellerId]);
    return (bool) $check->fetchColumn();
}

function getOrdersPerDay($pdo, $sellerId) {
    $statement = $pdo->prepare("
    SELECT DATE(orders.date_order) as day, COUNT(DISTINCT orders.id_order) as count 
    FROM orders 
    JOIN orders_items ON orders.id_order = orders_items.id_order
    JOIN products ON orders_items.id_product = products.id_product
    JOIN sellers ON products.id_seller = sellers.id_seller
    WHERE sellers.id_seller = :id
    AND orders.date_order >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(orders.date_order)
    ORDER BY day ASC
    ");

    $statement->bindValue(':id', $sellerId);
    $statement->execute();
    $results = $statement->fetchAll(PDO::FETCH_ASSOC);
    return $results;
}

function getSellerById($pdo, $sellerId) {
    $statement = $pdo->prepare("
        SELECT username, lastname, store_name, seller_rating FROM users JOIN sellers ON users.id_user = sellers.id_user WHERE sellers.id_seller = :id
    ");

    $statement->bindValue(':id', $sellerId);
    $statement->execute();
    $result = $statement->fetch(PDO::FETCH_ASSOC);
    return $result;
}

function getSellerStats($pdo, $sellerId) {

    $statement = $pdo->prepare("
        SELECT 
        COUNT(DISTINCT o.id_order) AS total_order,
        SUM(p.price * oi.quantity_order_items) AS total_revenue,
        COALESCE(
            SUM(p.price * oi.quantity_order_items) 
            / NULLIF(COUNT(DISTINCT o.id_order), 0),
            0
        ) AS avg_order_value
        FROM products p
        INNER JOIN orders_items oi ON p.id_product = oi.id_product

        INNER JOIN orders o ON oi.id_order = o.id_order
        WHERE p.id_seller = :sellerId
    ");

    $statement->bindValue(':sellerId', $sellerId);
    $statement->execute();
    $result = $statement->fetch(PDO::FETCH_ASSOC);
    return $result;
}

function getRevenuePerDay($pdo, $sellerId) {
    $statement = $pdo->prepare("
        SELECT DATE(orders.date_order) as day, SUM(price * quantity_order_items) as count 
        FROM orders 
        JOIN orders_items ON orders.id_order = orders_items.id_order
        JOIN products ON orders_items.id_product = products.id_product
        JOIN sellers ON products.id_seller = sellers.id_seller
        WHERE sellers.id_seller = :id
        AND orders.date_order >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(orders.date_order)
        ORDER BY day ASC
    ");

    $statement->bindValue(':id', $sellerId);
    $statement->execute();
    $result = $statement->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}

function getOrdersGrowth(array $ordersPerDay): array {
    $total = array_sum(array_column($ordersPerDay, 'count'));

    if ($total === 0) return ['label' => 'No orders', 'class' => 'grey'];
    if ($total >= 50) return ['label' => 'High', 'class' => 'green'];
    if ($total >= 10) return ['label' => '+' . $total . ' this week', 'class' => 'brown'];
    return ['label' => 'Low', 'class' => 'brown'];
}

function verifyAdminPassword($pdo, $adminId, $password) {
    $admin = getUserById($pdo, $adminId);
    if (!$admin) return false;
    return password_verify($password, $admin['password']);
}

function updateAdminSettings($pdo, $adminId, $username, $lastname, $email, $bio, $profileImage = null) {
    if ($profileImage) {
        $stmt = $pdo->prepare("
            UPDATE users 
            SET username = :username, lastname = :lastname, email = :email, bio = :bio, profile_image = :profile_image
            WHERE id_user = :id
        ");
        $stmt->bindValue(':profile_image', $profileImage);
    } else {
        $stmt = $pdo->prepare("
            UPDATE users 
            SET username = :username, lastname = :lastname, email = :email, bio = :bio
            WHERE id_user = :id
        ");
    }
    $stmt->bindValue(':username', $username);
    $stmt->bindValue(':lastname', $lastname);
    $stmt->bindValue(':email', $email);
    $stmt->bindValue(':bio', $bio);
    $stmt->bindValue(':id', $adminId);
    return $stmt->execute();
}

function getRevenueTrend(float $revenue): array {
    if ($revenue <= 0) return ['label' => 'No data', 'class' => 'grey'];
    if ($revenue >= 1000000) return ['label' => 'Excellent', 'class' => 'green'];
    if ($revenue >= 100000) return ['label' => 'Growing', 'class' => 'green'];
    if ($revenue >= 10000) return ['label' => 'Stable', 'class' => 'grey'];
    return ['label' => 'Low', 'class' => 'brown'];
}

function getCustomerInfo($pdo, $userId) {
    $stmt = $pdo->prepare("
    SELECT u.*, c.id_customer, c.address_customer
    FROM users u
    LEFT JOIN customers c ON c.id_user = u.id_user
    WHERE u.id_user = ?
    ");
    $stmt->execute([$userId]);
    return $stmt->fetch();
}

function getCustomerOrders($pdo, $customerId) {
    $stmt = $pdo->prepare("
        SELECT o.id_order, o.date_order, o.order_status,
               oi.quantity_order_items,
               p.name_product, p.description_product,
               p.product_image, p.price
        FROM orders o
        JOIN orders_items oi ON oi.id_order = o.id_order
        JOIN products p      ON p.id_product = oi.id_product
        WHERE o.id_customer = ?
        ORDER BY o.date_order DESC
    ");
    $stmt->execute([$customerId]);
    return $stmt->fetchAll();
}

function getTotalOrders($pdo, $customerId) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE id_customer = ?");
    $stmt->execute([$customerId]);
    return (int) $stmt->fetchColumn();
}

function getOrdersInTransit($pdo, $customerId) {
     $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE id_customer = ? AND order_status = 'shipped'");
    $stmt->execute([$customerId]);
    return (int)$stmt->fetchColumn();
}

function getOrdersDelivered($pdo, $customerId) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE id_customer = ? AND order_status = 'delivered'");
    $stmt->execute([$customerId]);
    return (int)$stmt->fetchColumn(); 
}

function statusLabel(string $status): string {
    return match($status) {
        'pending'    => 'Pending',
        'processing' => 'Processing',
        'shipped'    => 'In Transit',
        'delivered'  => 'Delivered',
        'cancelled'  => 'Cancelled',
        default      => ucfirst($status),
    };
}

function statusDotClass(string $status): string {
    return match($status) {
        'delivered' => 'delivered',
        'cancelled' => 'cancelled',
        default     => '',
    };
}

function statusIndicatorClass(string $status): string {
    return match($status) {
        'pending'    => 'yellow',
        'processing' => 'brown',
        'shipped'    => 'blue',
        'delivered'  => 'green',
        'cancelled'  => 'red',
        default      => 'grey',
    };
}

