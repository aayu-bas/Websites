<?php
require_once __DIR__ . '/../config/config.php';

$cartCount = getCartCount();

$slug= $_GET['slug'] ?? '';

if(empty($slug)){
    echo "Product not found!";
    // redirect(SITE_URL . '/pages/shop.php');
}

$product = getproductBySlug($slug);

if(!$product){
    redirect(SITE_URL . '/pages/shop.php');
}
$productId = (int)$product['product_id'];
$pageTitle= $product['product_name'];

//get product images
$images= getProductImages($product['product_id']);

// REVIEW SYSTEM
$canReview = false;
$reviewOrderId = 0;
$myReview = null;
$reviews = [];
$rating = [
    'average' => 0,
    'total' => 0
];

// Check if user has purchased and received this product
if (isLoggedIn()) {

    $userId = (int)getCurrentUserId();

    $orderSql = "SELECT oi.order_id
                 FROM order_items oi
                 JOIN orders o ON oi.order_id = o.order_id
                 WHERE oi.product_id = $productId
                 AND o.user_id = $userId
                 AND o.status = 'delivered'
                 ORDER BY o.created_at DESC
                 LIMIT 1";

    $orderResult = mysqli_query($conn, $orderSql);

    if ($orderResult && mysqli_num_rows($orderResult) > 0) {

        $order = mysqli_fetch_assoc($orderResult);

        $canReview = true;
        $reviewOrderId = (int)$order['order_id'];
    }
}


// Handle review submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {

    requireLogin();

    if (!verifyCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {

        setFlashMessage('error', 'Invalid request.');

    } else {

        $userId = (int)getCurrentUserId();

        $ratingValue = (int)($_POST['rating'] ?? 0);
        $title = sanitize($_POST['title'] ?? '');
        $reviewText = sanitize($_POST['review_text'] ?? '');

        // Verify that the user has received this product
        $orderSql = "SELECT oi.order_id
                     FROM order_items oi
                     JOIN orders o ON oi.order_id = o.order_id
                     WHERE oi.product_id = $productId
                     AND o.user_id = $userId
                     AND o.status = 'delivered'
                     LIMIT 1";

        $orderResult = mysqli_query($conn, $orderSql);

        $deliveredOrder = $orderResult
            ? mysqli_fetch_assoc($orderResult)
            : null;

        if (!$deliveredOrder) {

            setFlashMessage('error', 'You can review a product only after receiving it.');

        } elseif ($ratingValue < 1 || $ratingValue > 5) {

            setFlashMessage('error', 'Please select a valid rating.');

        } elseif (empty($reviewText)) {

            setFlashMessage('error', 'Please write your review.');

        } else {

            $orderId = (int)$deliveredOrder['order_id'];

            $title = mysqli_real_escape_string($conn, $title);
            $reviewText = mysqli_real_escape_string($conn, $reviewText);

            // Insert new review or update existing review
            $reviewSql = "INSERT INTO reviews
              (user_id, product_id, order_id, rating, title, review_text, is_approved)
              VALUES
              ($userId, $productId, $orderId, $ratingValue,
               '$title', '$reviewText', 1)

              ON DUPLICATE KEY UPDATE
              order_id = VALUES(order_id),
              rating = VALUES(rating),
              title = VALUES(title),
              review_text = VALUES(review_text),
              is_approved = 1,
              admin_reply = NULL,
              admin_reply_at = NULL";

            if (mysqli_query($conn, $reviewSql)) {

                setFlashMessage('success', 'Your review has been submitted successfully!');

            } else {

                setFlashMessage('error', 'Unable to submit your review.');
                error_log('Review error: ' . mysqli_error($conn));
            }
        }
    }

    redirect(SITE_URL . '/pages/product.php?slug=' . urlencode($slug) . '#reviews');
}

// Handle review deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_review'])) {

    requireLogin();

    if (!verifyCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {

        setFlashMessage('error', 'Invalid request.');

    } else {

        $userId = (int)getCurrentUserId();
        $reviewId = (int)($_POST['review_id'] ?? 0);

        // Delete only the logged-in user's own review
        $deleteSql = "DELETE FROM reviews
                      WHERE review_id = $reviewId
                      AND user_id = $userId
                      AND product_id = $productId";

        if (mysqli_query($conn, $deleteSql)) {

            if (mysqli_affected_rows($conn) > 0) {

                setFlashMessage('success', 'Your review has been deleted successfully!');

            } else {

                setFlashMessage('error', 'Review not found or you are not allowed to delete it.');
            }

        } else {

            setFlashMessage('error', 'Unable to delete your review.');
            error_log('Review deletion error: ' . mysqli_error($conn));
        }
    }

    redirect(SITE_URL . '/pages/product.php?slug=' . urlencode($slug) . '#reviews');
}


// Get current user's review
if (isLoggedIn()) {

    $userId = (int)getCurrentUserId();

    $myReviewSql = "SELECT *
                    FROM reviews
                    WHERE user_id = $userId
                    AND product_id = $productId
                    LIMIT 1";

    $myReviewResult = mysqli_query($conn, $myReviewSql);

    if ($myReviewResult) {
        $myReview = mysqli_fetch_assoc($myReviewResult);
    }
}


// Get approved reviews
$reviewsSql = "SELECT r.*, u.first_name, u.last_name
               FROM reviews r
               JOIN users u ON r.user_id = u.user_id
               WHERE r.product_id = $productId
               ORDER BY r.created_at DESC";

$reviewsResult = mysqli_query($conn, $reviewsSql);

if ($reviewsResult) {

    while ($row = mysqli_fetch_assoc($reviewsResult)) {
        $reviews[] = $row;
    }
}

// Calculate average rating
$ratingSql = "SELECT
                  AVG(rating) AS average_rating,
                  COUNT(*) AS total_reviews
              FROM reviews
              WHERE product_id = $productId";

$ratingResult = mysqli_query($conn, $ratingSql);

if ($ratingResult) {

    $ratingData = mysqli_fetch_assoc($ratingResult);

    $rating['average'] = round((float)$ratingData['average_rating'], 1);
    $rating['total'] = (int)$ratingData['total_reviews'];
}

//related products
$categoryId = (int)$product['category_id'];

$sql = "SELECT p.*, c.category_name, pi.image_path AS primary_image
        FROM products p
        JOIN categories c ON p.category_id = c.category_id
        LEFT JOIN product_images pi ON p.product_id = pi.product_id
        AND pi.is_primary = 1
        WHERE p.category_id = $categoryId
        AND p.product_id != $productId
        AND p.is_active = 1
        LIMIT 4";

$result = mysqli_query($conn, $sql);

$relatedProducts = [];

while ($row = mysqli_fetch_assoc($result)) {
    $relatedProducts[] = $row;
}

$extraCSS = '<link rel="stylesheet" href="' . ASSETS_URL . '/css/product.css">';
$extraCSS .= '<link rel="stylesheet" href="' . ASSETS_URL . '/css/reviews.css">';

require_once __DIR__ . '/../includes/header.php';

?>
<!-- breadcrumb -->
<div class="product-detail-page">
    <div class="container">
        <div style= "margin-top: 12px;margin-bottom: 20px; font-size:0.9rem; color:var(--color-gray);" >
            <a href="<?php echo SITE_URL; ?>/index.php">Home</a>
            <i class="fas fa-chevron-right" style="margin: 0 8px; font-size: 0.7rem;"></i>
            <a href="<?php echo SITE_URL; ?>/pages/shop.php?category=<?php echo $product['category_slug']; ?>">
                <?php echo htmlspecialchars($product['category_name']); ?>
            </a>   
            <i class="fas fa-chevron-right" style="margin: 0 8px; font-size: 0.7rem;"></i>
            <span><?php echo htmlspecialchars($product['product_name']); ?></span>
        </div>
        <div class="product-detail-grid">
            <div class="product-images">
                <div class="main-image">
                    <img src="<?php echo ASSETS_URL; ?>/images/products/<?php echo htmlspecialchars($images[0]['image_path'] ?? 'placeholder.jpg'); ?>" alt="<?php echo htmlspecialchars($images[0]['alt_text'] ?? $product['product_name']); ?>"
                        id="main-product-image">
                </div>
                <!-- Product Thumbnails -->
                <?php if (count($images) > 1): ?>
                    <div class="thumbnail-images">
                        <?php foreach ($images as $index => $image): ?>
                            <div class="thumbnail <?php echo $index === 0 ? 'active' : ''; ?>"
                                data-image="<?php echo ASSETS_URL; ?>/images/products/<?php echo htmlspecialchars($image['image_path']); ?>"
                                data-alt="<?php echo htmlspecialchars($image['alt_text'] ?? $product['product_name']); ?>">
                                <img src="<?php echo ASSETS_URL; ?>/images/products/<?php echo htmlspecialchars($image['image_path']); ?>"
                                    alt="<?php echo htmlspecialchars($image['alt_text'] ?? $product['product_name']); ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="product-info-detail" data-product-id="<?php echo $product['product_id']; ?>">
                <span class="category-badge"><?php echo htmlspecialchars($product['category_name']); ?></span>
                <h1><?php echo htmlspecialchars($product['product_name']); ?></h1>

                <!-- product rating -->
                <div class="price-detail">
                    <?php if($product['sale_price'] && $product['sale_price']<$product['price']):
                        $discount = round((($product['price']-$product['sale_price'])/$product['price'])*100);
                        ?>
                        <span class="current-price"><?php echo formatPrice($product['sale_price']); ?></span>
                    <span class="original-price"><?php echo formatPrice($product['price']); ?></span>
                    <span class="discount-badge">-<?php echo $discount; ?>% OFF</span>
                    <?php else: ?>
                    <span class="current-price"><?php echo formatPrice($product['price']); ?></span>
                    <?php endif; ?>
                </div>
                <div class="product-description">
                    <?php echo nl2br(htmlspecialchars($product['description'])); ?>
                </div>
                <div class="product-meta">
                    <?php if($product['sku']): ?>
                        <div class="meta-item">
                            <i class="fas fa-barcode"></i>
                            <span>SKU: <?php echo htmlspecialchars($product['sku']); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if($product['materials']): ?>
                        <div class="meta-item">
                            <i class="fas fa-layer-group"></i>
                            <span><?php echo htmlspecialchars($product['materials']); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($product['weight']): ?>
                        <div class="meta-item">
                            <i class="fas fa-weight-hanging"></i>
                            <span>Weight: <?php echo htmlspecialchars($product['weight']); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($product['dimensions']): ?>
                        <div class="meta-item">
                            <i class="fas fa-ruler-combined"></i>
                            <span>Size(in cm): <?php echo htmlspecialchars($product['dimensions']); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="meta-item">
                        <i class="fas fa-boxes"></i>
                        <span>Stock: <?php echo $product['stock_quantity'] > 0 ? $product['stock_quantity'] . ' available' : 'Out of stock'; ?></span>
                    </div>
                </div>
                <?php if($product['stock_quantity']>0):?>
                <div class="quantity-selector">
                    <label for="quantity">Quantity:</label>
                    <div class="quantity-control">
                        <button type="button" class="detail-qty-minus"><i class="fas fa-minus"></i></button>
                        <input type="number" class="quantity-input" value="1" min="1" max="<?php echo $product['stock_quantity']; ?>" data-max="<?php echo $product['stock_quantity']; ?>">
                        <button type="button" class="detail-qty-plus"><i class="fas fa-plus"></i></button>
                    </div>
                </div>
                <div class="product-actions-detail ">
                    <button type="button" class="btn btn-cart btn-large add-to-cart-btn" 
                        data-product-id="<?php echo $product['product_id']; ?>"
                        data-logged-in="<?php echo isLoggedIn() ? 'true' : 'false'; ?>"
                        title="Add to Cart">
                        <i class="fas fa-shopping-bag"></i> Add to Cart
                    </button>
                    <button class="btn btn-wishlist btn-large" onclick="toggleWishlistDetail(<?php echo $product['product_id']; ?>)">
                        <i class="fas fa-heart"></i> Wishlist
                    </button>
                </div>
                <?php else: ?>
                <div class="btn btn-large" style="background: var(--color-light-gray); color: var(--color-gray); cursor: not-allowed;">
                    <i class="fas fa-times-circle"></i> Out of Stock
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="product-tabs">
            <div class="tab-buttons">

            <button class="tab-btn active" data-tab="description">Description</button>

            <button class="tab-btn" data-tab="reviews">Reviews (<?php echo $rating['total']; ?>) </button>

            <button class="tab-btn" data-tab="shipping"> Shipping Info </button>

        </div>

            <div class="tab-content active" id="description">
                <h3>About this Product</h3>
                <p><?php echo nl2br(htmlspecialchars($product['description'])); ?></p>
                <?php if ($product['care_instructions']): ?>
                <h3 style="margin-top: 25px;">Care Instructions</h3>
                <p><?php echo nl2br(htmlspecialchars($product['care_instructions'])); ?></p>
                <?php endif; ?>
            </div>
            <!-- Reviews Tab -->
            <div class="tab-content" id="reviews">

                <h3>Customer Reviews</h3>

                <!-- Average Rating -->
                <div class="rating-summary">

                    <h2><?php echo number_format($rating['average'], 1); ?>
                        <span>/ 5</span>
                    </h2>

                    <div class="rating-stars">
                        <?php for ($i = 1; $i <= 5; $i++): ?>

                            <i class="fas fa-star"style="color: <?php echo $i <= round($rating['average']) ? '#f5b301' : '#ddd'; ?>;"></i>

                        <?php endfor; ?>
                    </div>

                    <p>Based on <?php echo $rating['total']; ?>customer reviews</p>

                </div>


                <!-- Review Form -->
                <div class="write-review">

                    <h3>
                        <?php echo $myReview ? 'Update Your Review' : 'Write a Review'; ?>
                    </h3>

                    <?php if (!isLoggedIn()): ?>

                        <p>
                            Please <a href="<?php echo SITE_URL; ?>/pages/login.php">login</a>
                            to write a review.
                        </p>

                    <?php else: ?>

                        <!-- Delete Existing Review -->
                        <?php if ($myReview): ?>

                            <form method="POST" action=""
                                onsubmit="return confirm('Are you sure you want to delete your review? This action cannot be undone.');">

                                <?php echo csrfField(); ?>

                                <input type="hidden" name="delete_review" value="1">

                                <input type="hidden" name="review_id"
                                    value="<?php echo (int)$myReview['review_id']; ?>">

                                <button type="submit" class="btn btn-delete-review">
                                    <i class="fas fa-trash-alt"></i>
                                    Delete My Review
                                </button>

                            </form>

                        <?php endif; ?>


                        <?php if (!$canReview): ?>

                            <p>
                                You can write a review after receiving this product.
                            </p>

                        <?php else: ?>

                            <!-- Submit or Update Review -->
                            <form method="POST" action="">

                                <?php echo csrfField(); ?>

                                <input type="hidden" name="submit_review" value="1">

                                <div class="form-group">

                                    <label>Your Rating</label>

                                    <div class="star-rating">

                                        <?php for ($i = 5; $i >= 1; $i--): ?>

                                            <input type="radio"
                                                name="rating"
                                                id="star<?php echo $i; ?>"
                                                value="<?php echo $i; ?>"
                                                <?php echo ($myReview && $myReview['rating'] == $i) ? 'checked' : ''; ?>
                                                required>

                                            <label for="star<?php echo $i; ?>"> ★</label>

                                        <?php endfor; ?>

                                    </div>

                                </div>

                                <div class="form-group">

                                    <label for="review_title">Review Title</label>

                                    <input type="text"
                                        name="title"
                                        id="review_title"
                                        maxlength="100"
                                        value="<?php echo htmlspecialchars($myReview['title'] ?? ''); ?>"
                                        placeholder="Give your review a title">

                                </div>

                                <div class="form-group">

                                    <label for="review_text">Your Review</label>

                                    <textarea name="review_text"
                                        id="review_text"
                                        rows="5"
                                        required
                                        placeholder="Share your experience with this product..."><?php echo htmlspecialchars($myReview['review_text'] ?? ''); ?></textarea>

                                </div>

                                <button type="submit" class="btn btn-primary">

                                    <i class="fas fa-paper-plane"></i>

                                    <?php echo $myReview ? 'Update Review' : 'Submit Review'; ?>

                                </button>

                            </form>

                        <?php endif; ?>

                    <?php endif; ?>

                </div>

                <!-- Display Customer Reviews -->
                <div class="customer-reviews">

                    <h3>Customer Feedback</h3>

                    <?php if (!empty($reviews)): ?>

                        <?php foreach ($reviews as $review): ?>

                            <!-- Customer Review -->
                            <div class="customer-review-item">

                                <div class="customer-review-header">

                                    <div>
                                        <h4>
                                            <?php echo htmlspecialchars($review['first_name'] . ' ' . $review['last_name']); ?>
                                        </h4>

                                        <small>
                                            <?php echo date('M d, Y', strtotime($review['created_at'])); ?>
                                        </small>
                                    </div>

                                    <div class="review-stars">

                                        <?php for ($i = 1; $i <= 5; $i++): ?>

                                            <i class="fas fa-star"
                                                style="color: <?php echo $i <= $review['rating'] ? '#f5b301' : '#ddd'; ?>;">
                                            </i>

                                        <?php endfor; ?>

                                    </div>

                                </div>

                                <?php if (!empty($review['title'])): ?>

                                    <h4>
                                        <?php echo htmlspecialchars($review['title']); ?>
                                    </h4>

                                <?php endif; ?>

                                <p>
                                    <?php echo nl2br(htmlspecialchars($review['review_text'])); ?>
                                </p>

                            </div>

                            <!-- Admin Reply (Below Customer Review) -->
                            <?php if (!empty($review['admin_reply'])): ?>

                                <div class="admin-review-reply">

                                    <strong>
                                        <i class="fas fa-store"></i>
                                        Yarnify's Reply
                                    </strong>

                                    <p>
                                        <?php echo nl2br(htmlspecialchars($review['admin_reply'])); ?>
                                    </p>

                                    <small>
                                        <?php echo date('M d, Y', strtotime($review['admin_reply_at'])); ?>
                                    </small>

                                </div>

                            <?php endif; ?>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <p>No reviews yet. Be the first to review this product!</p>

                    <?php endif; ?>

                </div>

            </div>



            <div class="tab-content" id="shipping">
                <h3>Shipping Information</h3>
                <ul style="list-style: none; line-height: 2;">
                    <li><i class="fas fa-truck" style="color: var(--color-purple); margin-right: 10px;"></i> Free shipping on orders over ₹999</li>
                    <li><i class="fas fa-clock" style="color: var(--color-purple); margin-right: 10px;"></i> Orders processed within 2-3 business days</li>
                    <li><i class="fas fa-box" style="color: var(--color-purple); margin-right: 10px;"></i> Standard delivery: 5-7 business days</li>
                    <li><i class="fas fa-undo" style="color: var(--color-purple); margin-right: 10px;"></i> 7-day return policy for unused items</li>
                    <li><i class="fas fa-shield-alt" style="color: var(--color-purple); margin-right: 10px;"></i> All items are carefully packaged to prevent damage</li>
                </ul>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {

    const mainImage = document.getElementById('main-product-image');
    const thumbnails = document.querySelectorAll('.thumbnail');

    thumbnails.forEach(function (thumbnail) {

        thumbnail.addEventListener('click', function () {

            const image = this.getAttribute('data-image');
            const alt = this.getAttribute('data-alt');

            // Change main image
            mainImage.src = image;
            mainImage.alt = alt;

            // Remove active class from all thumbnails
            thumbnails.forEach(function (item) {
                item.classList.remove('active');
            });

            // Add active class to clicked thumbnail
            this.classList.add('active');
        });

    });
    const addToCartButton = document.querySelector('.add-to-cart-btn');

    if (addToCartButton) {
        addToCartButton.addEventListener('click', function (event) {

            const isLoggedIn = this.getAttribute('data-logged-in') === 'true';

            if (!isLoggedIn) {
                event.preventDefault();
                event.stopImmediatePropagation();

                alert('Please login/register to add products to your cart.');
                return false;
            }
        });
    }

});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>