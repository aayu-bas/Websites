<?php 
require_once __DIR__ . '/../config/config.php';

$yarnColors = [
    ['name' => 'Soft Pink', 'hex' => '#f4b9e8', 'value' => 'Soft Pink'],
    ['name' => 'Lavender', 'hex' => '#8d6cf7', 'value' => 'Lavender'],
    ['name' => 'Mint Green', 'hex' => '#e0f8c5', 'value' => 'Mint Green'],
    ['name' => 'Cream', 'hex' => '#fff8e7', 'value' => 'Cream'],
    ['name' => 'Beige', 'hex' => '#f5e6d3', 'value' => 'Beige'],
    ['name' => 'Brown', 'hex' => '#8b6f47', 'value' => 'Brown'],
    ['name' => 'Yellow', 'hex' => '#ffffb7', 'value' => 'Yellow'],
    ['name' => 'Olive', 'hex' => '#7d9b45', 'value' => 'Olive Green'],
    ['name' => 'White', 'hex' => '#ffffff', 'value' => 'White'],
    ['name' => 'Red', 'hex' => '#e74c3c', 'value' => 'Red'],
    ['name' => 'Blue', 'hex' => '#3498db', 'value' => 'Blue'],
    ['name' => 'Black', 'hex' => '#000', 'value' => 'Black'],
];

$sizes = [
    ['label' => 'Mini (3-4 inches)', 'value' => 'Mini (3-4 inches)'],
    ['label' => 'Small (5-6 inches)', 'value' => 'Small (5-6 inches)'],
    ['label' => 'Medium (7-8 inches)', 'value' => 'Medium (7-8 inches)'],
    ['label' => 'Large (9-10 inches)', 'value' => 'Large (9-10 inches)'],
    ['label' => 'Extra Large (11+ inches)', 'value' => 'Extra Large (11+ inches)'],
    ['label' => 'Custom Size', 'value' => 'Custom Size'],
];

$productTypes = [
    ['value' => 'amigurumi', 'label' => 'Amigurumi (Stuffed Toy)', 'icon' => 'fa-paw'],
    ['value' => 'wearable', 'label' => 'Wearable (Clothing/Accessory)', 'icon' => 'fa-hat-cowboy'],
    ['value' => 'decor', 'label' => 'Home Decor', 'icon' => 'fa-home'],
    ['value' => 'character', 'label' => 'Character/Figure', 'icon' => 'fa-star'],
    ['value' => 'keychain', 'label' => 'Keychain/Bag Charm', 'icon' => 'fa-key'],
    ['value' => 'other', 'label' => 'Other (Specify in Notes)', 'icon' => 'fa-question-circle'],
];

$errors = [];
$success = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isLoggedIn()) {

    if (!verifyCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {

        $errors[] = 'Invalid request. Please try again.';

    } else {

        $userId = (int)getCurrentUserId();

        // EDIT OR DELETE EXISTING REQUEST
        if (isset($_POST['edit_request']) || isset($_POST['delete_request'])) {

            $requestId = (int)($_POST['request_id'] ?? 0);

            // Check ownership, status and 24-hour limit
            $sql = "SELECT * FROM custom_crochet_requests
                    WHERE request_id = $requestId
                    AND user_id = $userId";

            $result = mysqli_query($conn, $sql);
            $request = $result ? mysqli_fetch_assoc($result) : null;

            if (!$request) {

                $errors[] = 'Request not found.';

            } elseif ($request['status'] !== 'pending') {

                $errors[] = 'This request can no longer be modified.';

            } elseif (
                strtotime($request['created_at']) < time() - 86400 ||
                strtotime($request['created_at']) > time()
            ) {

                $errors[] = 'The 24-hour editing period has expired.';

            } else {

                // DELETE REQUEST
                if (isset($_POST['delete_request'])) {

                    $sql = "DELETE FROM custom_crochet_requests
                            WHERE request_id = $requestId
                            AND user_id = $userId
                            AND status = 'pending'";

                    if (mysqli_query($conn, $sql) &&
                        mysqli_affected_rows($conn) > 0) {

                        if (!empty($request['reference_image'])) {

                            $filePath = rtrim(CUSTOM_IMAGE_PATH, '/\\')
                                . DIRECTORY_SEPARATOR
                                . basename($request['reference_image']);

                            if (file_exists($filePath)) {
                                unlink($filePath);
                            }
                        }

                        $success = 'Your custom request has been deleted!';

                    } else {
                        $errors[] = 'Failed to delete request.';
                    }

                }

                // UPDATE REQUEST
                elseif (isset($_POST['edit_request'])) {

                    $productType = $_POST['product_type'] ?? '';
                    $color = $_POST['color'] ?? '';
                    $size = $_POST['size'] ?? '';
                    $quantity = max(1, (int)($_POST['quantity'] ?? 1));
                    $budget = (float)($_POST['budget'] ?? 0);
                    $notes = sanitize($_POST['notes'] ?? '');

                    if (empty($productType) || empty($color) ||
                        empty($size) || $budget <= 0) {

                        $errors[] = 'Please complete all required fields.';

                    } else {

                        $productType = mysqli_real_escape_string($conn, $productType);
                        $color = mysqli_real_escape_string($conn, $color);
                        $size = mysqli_real_escape_string($conn, $size);
                        $notes = mysqli_real_escape_string($conn, $notes);

                        // Keep old image unless a new one is uploaded
                        $referenceImage = $request['reference_image'];

                        if (
                            isset($_FILES['reference_image']) &&
                            $_FILES['reference_image']['error'] === UPLOAD_ERR_OK
                        ) {

                            $upload = uploadImage(
                                $_FILES['reference_image'],
                                CUSTOM_IMAGE_PATH,
                                'custom_'
                            );

                            if ($upload['success']) {
                                $referenceImage = $upload['filename'];
                            } else {
                                $errors[] = $upload['error'];
                            }
                        }

                        if (empty($errors)) {

                            $imageSQL = $referenceImage
                                ? "'" . mysqli_real_escape_string($conn, $referenceImage) . "'"
                                : "NULL";

                            $sql = "UPDATE custom_crochet_requests SET
                                    product_type = '$productType',
                                    color = '$color',
                                    size = '$size',
                                    quantity = $quantity,
                                    budget = $budget,
                                    reference_image = $imageSQL,
                                    notes = '$notes'
                                    WHERE request_id = $requestId
                                    AND user_id = $userId
                                    AND status = 'pending'
                                    AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";

                            if (mysqli_query($conn, $sql) &&
                                mysqli_affected_rows($conn) >= 0) {

                                // Remove old image if replaced
                                if (
                                    $referenceImage !== $request['reference_image'] &&
                                    !empty($request['reference_image'])
                                ) {

                                    $oldFile = rtrim(CUSTOM_IMAGE_PATH, '/\\')
                                        . DIRECTORY_SEPARATOR
                                        . basename($request['reference_image']);

                                    if (file_exists($oldFile)) {
                                        unlink($oldFile);
                                    }
                                }

                                $success = 'Your custom request has been updated!';

                            } else {
                                $errors[] = 'Failed to update request.';
                            }
                        }
                    }
                }
            }

        }

        // SUBMIT NEW REQUEST (EXISTING FUNCTIONALITY)
        else {

            $productType = $_POST['product_type'] ?? '';
            $color = $_POST['color'] ?? '';
            $size = $_POST['size'] ?? '';
            $quantity = max(1, intval($_POST['quantity'] ?? 1));
            $budget = floatval($_POST['budget'] ?? 0);
            $notes = sanitize($_POST['notes'] ?? '');

            if (empty($productType)) $errors[] = 'Please select a product type.';
            if (empty($color)) $errors[] = 'Please select a color.';
            if (empty($size)) $errors[] = 'Please select a size.';
            if ($budget <= 0) $errors[] = 'Please enter a valid budget.';

            $referenceImage = null;

            if (
                isset($_FILES['reference_image']) &&
                $_FILES['reference_image']['error'] === UPLOAD_ERR_OK
            ) {

                $upload = uploadImage(
                    $_FILES['reference_image'],
                    CUSTOM_IMAGE_PATH,
                    'custom_'
                );

                if ($upload['success']) {
                    $referenceImage = $upload['filename'];
                } else {
                    $errors[] = $upload['error'];
                }
            }

            if (empty($errors)) {

                $productType = mysqli_real_escape_string($conn, $productType);
                $color = mysqli_real_escape_string($conn, $color);
                $size = mysqli_real_escape_string($conn, $size);
                $notes = mysqli_real_escape_string($conn, $notes);

                $imageSQL = $referenceImage
                    ? "'" . mysqli_real_escape_string($conn, $referenceImage) . "'"
                    : "NULL";

                $sql = "INSERT INTO custom_crochet_requests
                        (user_id, product_type, color, size, quantity,
                         budget, reference_image, notes, status)
                        VALUES
                        ($userId, '$productType', '$color', '$size',
                         $quantity, $budget, $imageSQL, '$notes', 'pending')";

                if (mysqli_query($conn, $sql)) {

                    $success = 'Your custom crochet request has been submitted!';

                    $_POST = [];

                } else {

                    $errors[] = 'Failed to submit request. Please try again.';
                    error_log("Custom request error: " . mysqli_error($conn));
                }
            }
        }
    }
}



// Get user's custom requests
$userRequests = [];

if (isLoggedIn()) {

    $userId = (int)getCurrentUserId();

    $sql = "SELECT *
            FROM custom_crochet_requests
            WHERE user_id = $userId
            ORDER BY created_at DESC";

    $result = mysqli_query($conn, $sql);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $userRequests[] = $row;
        }
    }
}

$extraCSS = '<link rel="stylesheet" href="' . ASSETS_URL . '/css/custom-designer.css">';
$extraJS = '<script src="' . ASSETS_URL . '/js/custom.js"></script>';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="custom-designer-page">
    <div class="container">
        <div class="designer-intro">
            <h1>Custom Crochet Designer</h1>
            <p>Can't find what you are looking for? Design and share your envision with the custom crochet designer. Choose the type, colors, and size accordingly</p>
        </div>
        <?php if (!empty($errors)): ?>
            <div class="popup-overlay" id="messagePopup">
                <div class="popup-box error-popup">
                    <button class="popup-close" onclick="closePopup()">&times;</button>
                    <i class="fas fa-exclamation-circle popup-icon"></i>
                    <h3>Request Failed</h3>
                    <p><?php echo implode('<br>', array_map('htmlspecialchars', $errors)); ?></p>
                    <button class="popup-ok" onclick="closePopup()">OK</button>
                </div>
            </div>
        <?php endif; ?>

    <?php if ($success): ?>
        <div class="popup-overlay" id="messagePopup">
            <div class="popup-box success-popup">
                <button class="popup-close" onclick="closePopup()">&times;</button>
                <i class="fas fa-check-circle popup-icon"></i>
                <h3>Request Submitted!</h3>
                <p><?php echo htmlspecialchars($success); ?></p>
                <button class="popup-ok" onclick="closePopup()">OK</button>
            </div>
        </div>
    <?php endif; ?>
        <form method="POST" action="" enctype="multipart/form-data" class="designer-form custom-designer-form">
            <?php echo csrfField(); ?>

            <!-- product type -->
            <div class="form-group">
                <label> Select Product Type</label>
                <div class="size-options" style="justify-content: flex-start;">
                    <?php foreach ($productTypes as $type): ?>
                    <div class="size-option" data-value="<?php echo $type['value']; ?>" onclick="selectProductType(this)">
                        <i class="fas <?php echo $type['icon']; ?>"></i> <?php echo $type['label']; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="product_type" id="productTypeInput" required>
            </div>
            
            <!-- color selection -->
            <div class="form-group">
                <label><i class="fas fa-palette"></i> Select Color</label>
                <div class="color-options">
                    <?php foreach ($yarnColors as $color): ?>
                    <div class="color-option" 
                         style="background-color: <?php echo $color['hex']; ?>;" 
                         data-color="<?php echo $color['value']; ?>"
                         title="<?php echo $color['name']; ?>"
                         onclick="selectColor(this)">
                    </div>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="color" id="colorInput" required>
                <p style="margin-top: 8px; color: var(--color-gray); font-size: 0.9rem;" id="selectedColorName">Click a color to select</p>
            </div>

            <!-- size selection -->
             <div class="form-group">
                <label> Select Size</label>
                <div class="size-options" style="justify-content: flex-start;">
                    <?php foreach ($sizes as $size): ?>
                    <div class="size-option" data-size="<?php echo $size['value']; ?>" onclick="selectSize(this)">
                        <?php echo $size['label']; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="size" id="sizeInput" required>
            </div>

            <!-- Quantity & Budget -->
            <div class="form-row">
                <div class="form-group">
                    <label for="quantity"> Quantity</label>
                    <input type="number" id="quantity" name="quantity" value="1" min="1" max="50" required 
                           style="padding: 12px 16px; border: 2px solid var(--color-beige); border-radius:20px; font-family: inherit; width: 100%;">
                </div>

                <div class="form-group">
                    <label for="budget"> Your Budget (₹)</label>
                    <input type="number" id="budget" name="budget" placeholder="Enter your budget" min="50" required
                        style="padding: 12px 16px; border: 2px solid var(--color-beige); border-radius: 20px; font-family: inherit; width: 100%;">
                </div>
            </div>

            <!-- Reference Image -->
            <div class="form-group">
                <label><i class="fas fa-image"></i> Reference Image (Optional but Preferred)</label>
                <div class="file-upload-area">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <p>Drag & drop an image here or click to browse</p>
                    <p style="font-size: 0.8rem; color: var(--color-gray);">JPG, PNG, GIF, WebP (max 5MB)</p>
                    <p class="file-name"></p>
                    <input type="file" name="reference_image" accept="image/*" style="display: none;">
                </div>
            </div>

            <!-- Notes -->
            <div class="form-group">
                <label for="notes"><i class="fas fa-sticky-note"></i> Additional Notes</label>
                <textarea id="notes" name="notes" rows="4" placeholder="Describe your vision in detail - any specific features, patterns, accessories, or special requests..."
                    style="padding: 12px 16px; border: 2px solid var(--color-beige); border-radius:16px; font-family: inherit; width: 100%; resize: vertical;"></textarea>
            </div>

            <?php if (isLoggedIn()): ?>
            <button type="submit" class="btn btn-primary btn-large" style="width: 100%;">
                <i class="fas fa-paper-plane"></i> Submit Custom Request
            </button>
            <?php else: ?>
            <div style="text-align: center; padding: 20px; background: var(--color-light-pink); border-radius: var(--radius-md);">
                <p><a href="login.php" style="color: var(--color-purple); font-weight: 600;">Login</a> or <a href="register.php" style="color: var(--color-purple); font-weight: 600;">Register</a> to submit a custom request.</p>
            </div>
            <?php endif; ?>
        </form>

        <!-- My Custom Requests -->
        <?php if (!empty($userRequests)): ?>
        <div style="margin-top: 60px;">
            <div class="section-header">
                <h2>My Custom Requests</h2>
                <p>Track the status of your custom crochet orders</p>
            </div>
            <div class="requests-list">
                <?php foreach ($userRequests as $request): ?>
                <div class="request-card">
                    <div class="request-info">
                        <h4><?php echo ucfirst($request['product_type']); ?> - <?php echo htmlspecialchars($request['color']); ?></h4>
                        <div class="request-meta">
                            <span>Size: <?php echo htmlspecialchars($request['size']); ?></span>
                            <span> Qty: <?php echo $request['quantity']; ?></span>
                            <!-- <i class="fas fa-sort-numeric-up"></i> -->
                            <span><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($request['created_at'])); ?></span>
                        </div>
                        <?php if ($request['notes']): ?>
                        <p style="color: var(--color-gray); font-size: 0.9rem; margin-top: 10px;">
                            <i class="fas fa-comment"></i> <?php echo htmlspecialchars($request['notes']); ?>
                        </p>
                        <?php endif; ?>
                        <?php if ($request['admin_remarks']): ?>
                        <p style="color: var(--color-purple); font-size: 0.9rem; margin-top: 10px;">
                            <i class="fas fa-reply"></i> Admin: <?php echo htmlspecialchars($request['admin_remarks']); ?>
                        </p>
                        <?php endif; ?>
                    </div>
                    <div class="request-price">
                        <span class="request-status <?php echo $request['status']; ?>"><?php echo ucfirst($request['status']); ?></span>
                        <div style="margin-top: 10px;">
                            <span class="budget">Budget: <?php echo formatPrice($request['budget']); ?></span>
                            <?php if ($request['final_price']): ?>
                            <div class="final-price">Final: <?php echo formatPrice($request['final_price']); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                <?php
                $canManageRequest =
                    $request['status'] === 'pending' &&
                    strtotime($request['created_at']) >= time() - 86400 &&
                    strtotime($request['created_at']) <= time();
                ?>

                <div style="margin-top: 15px;">

                    <?php if ($canManageRequest): ?>

                        <!-- Edit Request Form -->
                        <details style="margin-bottom: 10px;">

                            <summary class="btn btn-outline"
                                    style="cursor: pointer; display: inline-block;">

                                <i class="fas fa-edit"></i> Edit Request

                            </summary>

                            <form method="POST" enctype="multipart/form-data"
                                style="margin-top: 15px; padding: 20px;
                                        background: #fff8fc; border-radius: 12px;">

                                <?php echo csrfField(); ?>

                                <input type="hidden" name="request_id"
                                    value="<?php echo (int)$request['request_id']; ?>">

                                <div class="form-group">
                                    <label>Product Type</label>

                                    <select name="product_type" required>
                                        <?php foreach ($productTypes as $type): ?>
                                            <option value="<?php echo htmlspecialchars($type['value']); ?>"
                                                <?php echo $request['product_type'] === $type['value'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($type['label']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label>Color</label>

                                    <select name="color" required>
                                        <?php foreach ($yarnColors as $yarnColor): ?>
                                            <option value="<?php echo htmlspecialchars($yarnColor['value']); ?>"
                                                <?php echo $request['color'] === $yarnColor['value'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($yarnColor['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label>Size</label>

                                    <select name="size" required>
                                        <?php foreach ($sizes as $sizeOption): ?>
                                            <option value="<?php echo htmlspecialchars($sizeOption['value']); ?>"
                                                <?php echo $request['size'] === $sizeOption['value'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($sizeOption['label']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-row">

                                    <div class="form-group">
                                        <label>Quantity</label>

                                        <input type="number" name="quantity"
                                            min="1" max="50"
                                            value="<?php echo (int)$request['quantity']; ?>"
                                            required>
                                    </div>

                                    <div class="form-group">
                                        <label>Budget (₹)</label>

                                        <input type="number" name="budget"
                                            min="50" step="0.01"
                                            value="<?php echo htmlspecialchars($request['budget']); ?>"
                                            required>
                                    </div>

                                </div>

                                <div class="form-group">
                                    <label>Reference Image</label>

                                    <?php if (!empty($request['reference_image'])): ?>

                                        <div style="margin-bottom: 10px;">
                                            <img
                                                src="<?php echo ASSETS_URL; ?>/images/custom/<?php echo rawurlencode(basename($request['reference_image'])); ?>"
                                                alt="Reference image"
                                                style="width: 100px; height: 100px;
                                                    object-fit: cover; border-radius: 8px;">
                                        </div>

                                        <small>Upload another image to replace the current one.</small>

                                    <?php endif; ?>

                                    <input type="file" name="reference_image"
                                        accept="image/*">
                                </div>

                                <div class="form-group">
                                    <label>Additional Notes</label>

                                    <textarea name="notes" rows="3"><?php echo htmlspecialchars($request['notes']); ?></textarea>
                                </div>

                                <button type="submit" name="edit_request"
                                        value="1" class="btn btn-primary">

                                    <i class="fas fa-save"></i> Save Changes

                                </button>

                            </form>

                        </details>

                        <!-- Delete Request Form -->
                        <form method="POST"
                            onsubmit="return confirm('Are you sure you want to delete this custom request?');">

                            <?php echo csrfField(); ?>

                            <input type="hidden" name="request_id"
                                value="<?php echo (int)$request['request_id']; ?>">

                            <button type="submit" name="delete_request"
                                    value="1" class="btn btn-danger">

                                <i class="fas fa-trash"></i> Delete Request

                            </button>

                        </form>

                        <small style="display: block; color: #888; margin-top: 8px;">
                            <i class="fas fa-clock"></i>
                            You can edit or delete this request within 24 hours of submission.
                        </small>

                    <?php else: ?>

                        <p style="color: #999; font-size: 0.85rem; margin-top: 10px;">
                            <i class="fas fa-lock"></i>

                            <?php if ($request['status'] !== 'pending'): ?>
                                This request is being processed or has already been reviewed.
                            <?php else: ?>
                                The 24-hour editing period has expired.
                            <?php endif; ?>

                        </p>

                    <?php endif; ?>

                </div>

                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<script>
function selectProductType(element) {
    // Remove selected only from product type options
    const productTypeOptions = element
        .closest('.form-group')
        .querySelectorAll('.size-option');

    productTypeOptions.forEach(option => {
        option.classList.remove('selected');
    });

    // Select clicked product type
    element.classList.add('selected');

    // Store selected value
    document.getElementById('productTypeInput').value = element.dataset.value;
}


function selectColor(element) {
    // Remove selected from colors only
    const colorOptions = element
        .closest('.form-group')
        .querySelectorAll('.color-option');

    colorOptions.forEach(option => {
        option.classList.remove('selected');
    });

    // Select clicked color
    element.classList.add('selected');

    // Store selected value
    document.getElementById('colorInput').value = element.dataset.color;

    // Display selected color
    document.getElementById('selectedColorName').textContent =
        'Selected: ' + element.dataset.color;
}


function selectSize(element) {
    // Remove selected only from size options
    const sizeOptions = element
        .closest('.form-group')
        .querySelectorAll('.size-option');

    sizeOptions.forEach(option => {
        option.classList.remove('selected');
    });

    // Select clicked size
    element.classList.add('selected');

    // Store selected value
    document.getElementById('sizeInput').value = element.dataset.size;
}
function closePopup() {
    const popup = document.getElementById('messagePopup');

    if (popup) {
        popup.style.display = 'none';
    }
}

// Close popup when clicking outside the popup box
document.addEventListener('click', function(event) {
    const popup = document.getElementById('messagePopup');

    if (popup && event.target === popup) {
        closePopup();
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
