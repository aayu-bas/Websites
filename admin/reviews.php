<?php

require_once __DIR__ . '/../config/config.php';

// Check admin login
if (!isset($_SESSION['admin_id'])) {
    redirect(SITE_URL . '/admin/login.php');
}

$pageTitle = 'Manage Reviews';


// Handle admin actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        setFlashMessage('error', 'Invalid request.');
        redirect(SITE_URL . '/admin/reviews.php');
    }

    $reviewId = (int)($_POST['review_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($reviewId > 0 && $action === 'reply') {

        $reply = trim($_POST['admin_reply'] ?? '');

        if ($reply === '') {

            setFlashMessage('error', 'Please write a reply.');

        } else {

            $reply = mysqli_real_escape_string($conn, $reply);

            $sql = "UPDATE reviews
                    SET admin_reply = '$reply',
                        admin_reply_at = NOW()
                    WHERE review_id = $reviewId";

            if (mysqli_query($conn, $sql)) {
                setFlashMessage('success', 'Reply posted successfully!');
            } else {
                setFlashMessage('error', 'Unable to post reply.');
            }
        }

    } elseif ($reviewId > 0 && $action === 'delete') {

        $sql = "DELETE FROM reviews
                WHERE review_id = $reviewId";

        if (mysqli_query($conn, $sql)) {
            setFlashMessage('success', 'Review deleted successfully!');
        } else {
            setFlashMessage('error', 'Unable to delete review.');
        }
    }

    redirect(SITE_URL . '/admin/reviews.php');
}


// Get all reviews
$reviews = [];

$sql = "SELECT
            r.*,
            u.first_name,
            u.last_name,
            p.product_name

        FROM reviews r

        JOIN users u
            ON r.user_id = u.user_id

        JOIN products p
            ON r.product_id = p.product_id

        ORDER BY r.created_at DESC";

$result = mysqli_query($conn, $sql);

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $reviews[] = $row;
    }
}

require_once __DIR__ . '/includes/header.php';

?>

<div class="container" style="padding: 40px 20px;">

    <h1>Manage Reviews</h1>

    <p>View customer feedback, reply to reviews, or remove inappropriate reviews.</p>

    <?php if (!empty($reviews)): ?>

        <?php foreach ($reviews as $review): ?>

            <div class="review-admin-card"
                 style="border: 1px solid #eee; padding: 20px; margin: 20px 0; border-radius: 10px;">

                <h3>
                    <?php echo htmlspecialchars($review['product_name']); ?>
                </h3>

                <p>
                    <strong>Customer:</strong>

                    <?php
                    echo htmlspecialchars(
                        $review['first_name'] . ' ' . $review['last_name']
                    );
                    ?>
                </p>

                <p style="color: #f5b301; font-size: 20px;">

                    <?php for ($i = 1; $i <= 5; $i++): ?>

                        <?php echo $i <= $review['rating'] ? '★' : '☆'; ?>

                    <?php endfor; ?>

                </p>

                <h4>
                    <?php echo htmlspecialchars($review['title'] ?? ''); ?>
                </h4>

                <p>
                    <?php echo nl2br(htmlspecialchars($review['review_text'])); ?>
                </p>

                <small>
                    Posted on:
                    <?php echo date('M d, Y', strtotime($review['created_at'])); ?>
                </small>


                <hr>


                <!-- Existing Admin Reply -->

                <?php if (!empty($review['admin_reply'])): ?>

                    <div style="background: #fff9fc; padding: 15px; border-radius: 8px;">

                        <strong>Your Reply:</strong>

                        <p>
                            <?php echo nl2br(htmlspecialchars($review['admin_reply'])); ?>
                        </p>

                        <small>
                            <?php echo date('M d, Y', strtotime($review['admin_reply_at'])); ?>
                        </small>

                    </div>

                <?php endif; ?>


                <!-- Reply Form -->

                <form method="POST" style="margin-top: 15px;">

                    <?php echo csrfField(); ?>

                    <input type="hidden" name="review_id"
                           value="<?php echo $review['review_id']; ?>">

                    <input type="hidden" name="action" value="reply">

                    <label>
                        <strong>
                            <?php echo !empty($review['admin_reply']) ? 'Update Reply' : 'Write a Reply'; ?>
                        </strong>
                    </label>

                    <textarea
                        name="admin_reply"
                        rows="3"
                        required
                        style="width: 100%; padding: 12px; margin: 10px 0; border-radius: 8px; border: 1px solid #ddd;"
                        placeholder="Write your response..."
                    ><?php echo htmlspecialchars($review['admin_reply'] ?? ''); ?></textarea>

                    <button type="submit" class="btn btn-primary">

                        <?php echo !empty($review['admin_reply']) ? 'Update Reply' : 'Post Reply'; ?>

                    </button>

                </form>


                <!-- Delete Form -->

                <form method="POST"
                      style="margin-top: 10px;"
                      onsubmit="return confirm('Are you sure you want to delete this review?');">

                    <?php echo csrfField(); ?>

                    <input type="hidden" name="review_id"
                           value="<?php echo $review['review_id']; ?>">

                    <input type="hidden" name="action" value="delete">

                    <button type="submit" class="btn btn-danger">
                        Delete Review
                    </button>

                </form>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <p>No customer reviews yet.</p>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>