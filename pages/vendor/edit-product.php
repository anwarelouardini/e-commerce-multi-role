<?php
require_once __DIR__ . '/../../includes/functions.php';

require_role(ROLE_SELLER);
$sellerId = current_seller_id($pdo);

$categories = getCategories($pdo);

// Le produit est chargé depuis la base, uniquement s'il appartient au vendeur connecté
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$product = $id ? getProductForSeller($pdo, $id, $sellerId) : false;

if (!$product) {
  redirect('pages/vendor/product-overview.php');
}

$errs = [
  'productName' => '',
  'price' => '',
  'stockQuantity' => '',
  'category' => '',
  'image' => '',
];

// Valeurs affichées dans le formulaire (celles envoyées si le formulaire a des erreurs)
$form = [
  'name'        => $product['name_product'],
  'description' => $product['description_product'],
  'price'       => $product['price'],
  'quantity'    => $product['quantity_product'],
  'id_categorie'=> (int) $product['id_categorie'],
];
$productImage = $product['product_image'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $form['name']         = trim((string) ($_POST['productName'] ?? ''));
  $form['description']  = trim((string) ($_POST['productDescription'] ?? ''));
  $form['price']        = $_POST['price'] ?? '';
  $form['quantity']     = $_POST['stockQuantity'] ?? '';
  $form['id_categorie'] = (int) ($_POST['category'] ?? 0);

  if ($form['name'] === '' || mb_strlen($form['name']) > 150)
      $errs['productName'] = 'Product name is required (150 characters max)';

  if (!is_numeric($form['price']) || (float) $form['price'] <= 0 || (float) $form['price'] > 1000000)
      $errs['price'] = 'Price must be greater than 0';

  if (filter_var($form['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]) === false)
      $errs['stockQuantity'] = 'Stock quantity must be a whole number (0 or more)';

  if (!in_array($form['id_categorie'], array_map('intval', array_column($categories, 'id_categorie')), true))
      $errs['category'] = 'Please choose a valid category';

  if (empty(array_filter($errs))) {
    $upload = handle_image_upload($_FILES['mainImage'] ?? null, __DIR__ . '/../../assets/images/products', 'product');

    if (!$upload['ok']) {
      $errs['image'] = $upload['error'];
    } else {
      updateProduct($pdo, $id, $sellerId, [
        'name'         => $form['name'],
        'description'  => $form['description'],
        'price'        => (float) $form['price'],
        'quantity'     => (int) $form['quantity'],
        'id_categorie' => $form['id_categorie'],
        // Nouvelle image si envoyée, sinon on garde celle en base (jamais une valeur venant du formulaire)
        'image'        => $upload['filename'] ?? $productImage,
      ]);
      redirect('pages/vendor/product-overview.php');
    }
  }
}

$header = 'custom-nav';
$headerTitle = 'GAAM Sellers';
$backLink = BASE_URL . 'pages/vendor/product-overview.php';
$pathJSModule = 'assets/js/pages/vendor/edit-product.js';

require_once __DIR__ . '/../../includes/header.php';
?>

    <header class="header container u-margin-top-med">
      <h1 class="heading-primary heading-primary--med">Edit Product</h1>
    </header>

    <main class="container">
      <form class="form u-margin-top-med" method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
      <div class="grid-container--product">
        <!-- Core information container -->
        <div class="core-information-container u-margin-top-small">
          <div class="core-information-header">
            <svg
              xmlns="http://www.w3.org/2000/svg"
              width="16"
              height="16"
              fill="currentColor"
              class="bi bi-pencil-square"
              viewBox="0 0 16 16"
            >
              <path
                d="M15.502 1.94a.5.5 0 0 1 0 .706L14.459 3.69l-2-2L13.502.646a.5.5 0 0 1 .707 0l1.293 1.293zm-1.75 2.456-2-2L4.939 9.21a.5.5 0 0 0-.121.196l-.805 2.414a.25.25 0 0 0 .316.316l2.414-.805a.5.5 0 0 0 .196-.12l6.813-6.814z"
              />
              <path
                fill-rule="evenodd"
                d="M1 13.5A1.5 1.5 0 0 0 2.5 15h11a1.5 1.5 0 0 0 1.5-1.5v-6a.5.5 0 0 0-1 0v6a.5.5 0 0 1-.5.5h-11a.5.5 0 0 1-.5-.5v-11a.5.5 0 0 1 .5-.5H9a.5.5 0 0 0 0-1H2.5A1.5 1.5 0 0 0 1 2.5z"
              />
            </svg>
            <h2 class="heading-primary heading-primary--sm">
              General Information
            </h2>
          </div>

          <div class="core-information-main">
            
              <label
                class="heading-secondary heading-secondary"
                for="productTitle"
                >Product title</label
              >

              <?php if(!empty($errs['productName'])): ?>
                <p class="error"><?= e($errs['productName']) ?></p>
              <?php endif; ?>
              <input
                id="productTitle"
                name="productName"
                class="form-input"
                type="text"
                maxlength="150"
                required
                value="<?= e($form['name']) ?>"
                placeholder="e.g Silk Meridian Evening Gown"
              />


              <label
                class="heading-secondary heading-secondary"
                for="productDescription"
                >Descriptif</label
              >
              <textarea
                id="productDescription"
                class="form-input"
                name="productDescription"
                id="productDescription"
                placeholder="Describe the craftsmanship materials and fit..."
              ><?= e($form['description']) ?></textarea>

          </div>
        </div>

        <!-- Price Container -->

        <div class="logistics-container u-margin-top-small">
          <div class="core-information-header">
            <svg
              class="logistics__icon"
              xmlns="http://www.w3.org/2000/svg"
              width="16"
              height="16"
              fill="currentColor"
              class="bi bi-tag-fill"
              viewBox="0 0 16 16"
            >
              <path
                d="M2 1a1 1 0 0 0-1 1v4.586a1 1 0 0 0 .293.707l7 7a1 1 0 0 0 1.414 0l4.586-4.586a1 1 0 0 0 0-1.414l-7-7A1 1 0 0 0 6.586 1zm4 3.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0"
              />
            </svg>
            <h2 class="heading-primary heading-primary--sm">Logistics</h2>
          </div>
            <label class="heading-secondary heading-secondary--blue" for="price"
              >Base price</label
            >

            <div class="input-wrap">
              <svg
                class="form-input__icon"
                xmlns="http://www.w3.org/2000/svg"
                width="16"
                height="16"
                fill="currentColor"
                class="bi bi-currency-dollar"
                viewBox="0 0 16 16"
              >
                <path
                  d="M4 10.781c.148 1.667 1.513 2.85 3.591 3.003V15h1.043v-1.216c2.27-.179 3.678-1.438 3.678-3.3 0-1.59-.947-2.51-2.956-3.028l-.722-.187V3.467c1.122.11 1.879.714 2.07 1.616h1.47c-.166-1.6-1.54-2.748-3.54-2.875V1H7.591v1.233c-1.939.23-3.27 1.472-3.27 3.156 0 1.454.966 2.483 2.661 2.917l.61.162v4.031c-1.149-.17-1.94-.8-2.131-1.718zm3.391-3.836c-1.043-.263-1.6-.825-1.6-1.616 0-.944.704-1.641 1.8-1.828v3.495l-.2-.05zm1.591 1.872c1.287.323 1.852.859 1.852 1.769 0 1.097-.826 1.828-2.2 1.939V8.73z"
                />
              </svg>

              <input
                id="basePrice"
                name="price"
                class="form-input--2 form-input--logo"
                type="number"
                step="0.01"
                min="0.01"
                required
                value="<?= e($form['price']) ?>"
                placeholder="0.00"
              />
              
            </div>
            <?php if(!empty($errs['price'])): ?>
              <p class="error"><?= e($errs['price']) ?></p>
            <?php endif; ?>
            
            <label
              class="heading-secondary heading-secondary--blue"
              for="stockQuantity"
              >Stock Quantity</label
            >

            <input
              id="stockQty"
              name="stockQuantity"
              class="form-input--2"
              type="number"
              min="0"
              required
              value="<?= e($form['quantity']) ?>"
              placeholder="0"
            />
            <?php if(!empty($errs['stockQuantity'])): ?>
              <p class="error"><?= e($errs['stockQuantity']) ?></p>
            <?php endif; ?>
        </div>

        <!-- Gallery Container -->
        <div class="media-gallery-container u-margin-top-small">
          <div class="core-information-header">
            <svg
              xmlns="http://www.w3.org/2000/svg"
              width="16"
              height="16"
              fill="currentColor"
              class="bi bi-image-fill"
              viewBox="0 0 16 16"
            >
              <path
                d="M.002 3a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-12a2 2 0 0 1-2-2zm1 9v1a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5l-3.777-1.947a.5.5 0 0 0-.577.093l-3.71 3.71-2.66-1.772a.5.5 0 0 0-.63.062zm5-6.5a1.5 1.5 0 1 0-3 0 1.5 1.5 0 0 0 3 0"
              />
            </svg>
            <h2 class="heading-primary heading-primary--sm">
              Core information
            </h2>
          </div>

          <div class="media-container">
            <div
              class="media-img-container media-img-container--1 media-img-container--product u-margin-top-med"
            >
              <!-- State 1: Image exists -->
              <img
                class="main-product-img"
                src="<?= e(product_image_url($productImage)) ?>"
                alt=""
              />
              <a class="" href="#"></a>
              <button class="media-img__delete">
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  width="16"
                  height="16"
                  fill="currentColor"
                  class="bi bi-trash-fill"
                  viewBox="0 0 16 16"
                >
                  <path
                    d="M2.5 1a1 1 0 0 0-1 1v1a1 1 0 0 0 1 1H3v9a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V4h.5a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H10a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1zm3 4a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 .5-.5M8 5a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7A.5.5 0 0 1 8 5m3 .5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 1 0"
                  />
                </svg>
              </button>

              <!-- State 2: No imtage exists -->
              <div class="upload-prompt">
                <!-- input field -->
                 <?php if(!empty($errs['image'])): ?>
                   <p class="error"><?= e($errs['image']) ?></p>
                 <?php endif; ?>
                <input
                  type="file"
                  id="mainImage"
                  name="mainImage"
                  accept="image/png, image/jpeg"
                  style="display: none"
                />

                <!-- upload icon and text -->
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  width="30"
                  height="30"
                  fill="currentColor"
                  class="bi bi-cloud-arrow-up-fill"
                  viewBox="0 0 16 16"
                >
                  <path
                    d="M8 2a5.53 5.53 0 0 0-3.594 1.342c-.766.66-1.321 1.52-1.464 2.383C1.266 6.095 0 7.555 0 9.318 0 11.366 1.708 13 3.781 13h8.906C14.502 13 16 11.57 16 9.773c0-1.636-1.242-2.969-2.834-3.194C12.923 3.999 10.69 2 8 2m2.354 5.146a.5.5 0 0 1-.708.708L8.5 6.707V10.5a.5.5 0 0 1-1 0V6.707L6.354 7.854a.5.5 0 1 1-.708-.708l2-2a.5.5 0 0 1 .708 0z"
                  />
                </svg>
                <h3 class="heading-secondary u-margin-top-small">
                  Upload Main Image
                </h3>
                <p class="paragraph">PNG, JPG up to 10MB</p>
              </div>
            </div>

            <div class="media-img-container">
              <input
                type="file"
                accept="image/png, image/jpeg"
                style="display: none"
              />

              <div class="add-img">+</div>
              <button class="media-img__delete" style="display: none">
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  width="16"
                  height="16"
                  fill="currentColor"
                  class="bi bi-trash-fill"
                  viewBox="0 0 16 16"
                >
                  <path
                    d="M2.5 1a1 1 0 0 0-1 1v1a1 1 0 0 0 1 1H3v9a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V4h.5a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H10a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1zm3 4a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 .5-.5M8 5a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7A.5.5 0 0 1 8 5m3 .5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 1 0"
                  />
                </svg>
              </button>
            </div>
            <div class="media-img-container">
              <input
                type="file"
                accept="image/png, image/jpeg"
                style="display: none"
              />

              <div class="add-img">+</div>
              <button class="media-img__delete" style="display: none">
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  width="16"
                  height="16"
                  fill="currentColor"
                  class="bi bi-trash-fill"
                  viewBox="0 0 16 16"
                >
                  <path
                    d="M2.5 1a1 1 0 0 0-1 1v1a1 1 0 0 0 1 1H3v9a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V4h.5a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H10a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1zm3 4a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 .5-.5M8 5a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7A.5.5 0 0 1 8 5m3 .5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 1 0"
                  />
                </svg>
              </button>
            </div>
            <div class="media-img-container">
              <input
                type="file"
                accept="image/png, image/jpeg"
                style="display: none"
              />

              <div class="add-img">+</div>
              <button class="media-img__delete" style="display: none">
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  width="16"
                  height="16"
                  fill="currentColor"
                  class="bi bi-trash-fill"
                  viewBox="0 0 16 16"
                >
                  <path
                    d="M2.5 1a1 1 0 0 0-1 1v1a1 1 0 0 0 1 1H3v9a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V4h.5a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H10a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1zm3 4a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 .5-.5M8 5a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7A.5.5 0 0 1 8 5m3 .5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 1 0"
                  />
                </svg>
              </button>
            </div>
            <div class="media-img-container">
              <input
                type="file"
                accept="image/png, image/jpeg"
                style="display: none"
              />

              <div class="add-img">+</div>
              <button class="media-img__delete" style="display: none">
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  width="16"
                  height="16"
                  fill="currentColor"
                  class="bi bi-trash-fill"
                  viewBox="0 0 16 16"
                >
                  <path
                    d="M2.5 1a1 1 0 0 0-1 1v1a1 1 0 0 0 1 1H3v9a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V4h.5a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H10a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1zm3 4a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 .5-.5M8 5a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7A.5.5 0 0 1 8 5m3 .5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 1 0"
                  />
                </svg>
              </button>
            </div>
          </div>
        </div>

        <div class="right-container">
          <!-- Categorization -->
          <div class="categorization-container u-margin-top-small">
            <div class="core-information-header">
              <svg
                xmlns="http://www.w3.org/2000/svg"
                width="16"
                height="16"
                fill="currentColor"
                class="bi bi-tag-fill"
                viewBox="0 0 16 16"
              >
                <path
                  d="M2 1a1 1 0 0 0-1 1v4.586a1 1 0 0 0 .293.707l7 7a1 1 0 0 0 1.414 0l4.586-4.586a1 1 0 0 0 0-1.414l-7-7A1 1 0 0 0 6.586 1zm4 3.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0"
                />
              </svg>
              <h2 class="heading-primary heading-primary--sm">
                Categorization
              </h2>
            </div>
            <div class="btn-container btn-container--2 u-margin-top-small">
              <?php if(!empty($errs['category'])): ?>
                <p class="error"><?= e($errs['category']) ?></p>
              <?php endif; ?>
              <select name="category" class="btn btn-secondary btn-categorization btn--active">
                <?php foreach($categories as $category): ?>
                <option 
                    value="<?= e($category['id_categorie']) ?>"
                    <?= (int) $category['id_categorie'] === $form['id_categorie'] ? 'selected' : '' ?>
                >
                    <?= e($category['name_categorie']) ?>
                </option>
                <?php endforeach; ?>
              </select>
              <a href="#" class="btn btn-secondary btn-add">+ New</a>
            </div>
          </div>

          <!-- Submit button -->

          <div class="btn-container btn-container--3">
            <a
              id="newCategory"
              href="#"
              class="btn btn-primary btn-primary--transparent"
              ><svg
                xmlns="http://www.w3.org/2000/svg"
                width="16"
                height="16"
                fill="currentColor"
                class="bi bi-x"
                viewBox="0 0 16 16"
              >
                <path
                  d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708"
                /></svg
              >Close</a
            >
            <button id="confirmEditBtn" href="#" class="btn btn-primary"
              ><svg
                xmlns="http://www.w3.org/2000/svg"
                width="16"
                height="16"
                fill="currentColor"
                class="bi bi-floppy-fill"
                viewBox="0 0 16 16"
              >
                <path
                  d="M0 1.5A1.5 1.5 0 0 1 1.5 0H3v5.5A1.5 1.5 0 0 0 4.5 7h7A1.5 1.5 0 0 0 13 5.5V0h.086a1.5 1.5 0 0 1 1.06.44l1.415 1.414A1.5 1.5 0 0 1 16 2.914V14.5a1.5 1.5 0 0 1-1.5 1.5H14v-5.5A1.5 1.5 0 0 0 12.5 9h-9A1.5 1.5 0 0 0 2 10.5V16h-.5A1.5 1.5 0 0 1 0 14.5z"
                />
                <path
                  d="M3 16h10v-5.5a.5.5 0 0 0-.5-.5h-9a.5.5 0 0 0-.5.5zm9-16H4v5.5a.5.5 0 0 0 .5.5h7a.5.5 0 0 0 .5-.5zM9 1h2v4H9z"
                /></svg
              >Save product</button
            >
          </div>
        </div>
      </div>
      </form>
    </main>
  </body>
</html>
