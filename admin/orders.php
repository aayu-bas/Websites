<?php

$adminTitle = 'Orders';

require_once __DIR__ . '/../config/config.php';

$action = $_GET['action'] ?? 'list';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_cancel_order'])) {

    $orderId = (int)($_POST['order_id'] ?? 0);
    $reason = trim($_POST['cancellation_reason'] ?? '');

    if (!$orderId) {
        setFlashMessage('error', 'Invalid order.');
        redirect(ADMIN_URL . '/orders.php');
    }

    if (empty($reason)) {
        setFlashMessage('error', 'Please provide a cancellation reason.');
        redirect(
            ADMIN_URL . '/orders.php?action=view&id=' . $orderId
        );
    }

    $reason = mysqli_real_escape_string($conn, $reason);

    // Start transaction
    mysqli_begin_transaction($conn);

    try {
        $orderSql = "SELECT order_id, order_number, status FROM orders WHERE order_id = $orderId
            LIMIT 1 FOR UPDATE";

        $orderResult = mysqli_query($conn, $orderSql);

        if (!$orderResult || mysqli_num_rows($orderResult) === 0) {
            throw new Exception('Order not found.');
        }

        $order = mysqli_fetch_assoc($orderResult);

        $currentStatus = strtolower($order['status']);

        /*Prevent cancelling an already cancelled/delivered order*/
        if ($currentStatus === 'cancelled') {
            throw new Exception('This order has already been cancelled.');
        }

        if ($currentStatus === 'delivered') {
            throw new Exception('A delivered order cannot be cancelled.');
        }

        /*Get order items*/
        $itemsSql = " SELECT product_id, quantity FROM order_items WHERE order_id = $orderId FOR UPDATE";

        $itemsResult = mysqli_query($conn, $itemsSql);

        if (!$itemsResult) {
            throw new Exception('Unable to retrieve order items.');
        }

        /*Restore product stock*/
        while ($item = mysqli_fetch_assoc($itemsResult)) {

            $productId = (int)$item['product_id'];
            $quantity = (int)$item['quantity'];

            if ($productId <= 0 || $quantity <= 0) {
                continue;
            }

            $restoreStockSql = " UPDATE products SET stock_quantity = stock_quantity + $quantity WHERE product_id = $productId";

            if (!mysqli_query($conn, $restoreStockSql)) {
                throw new Exception('Unable to restore product stock.');
            }
        }
        $cancelSql = " UPDATE orders SET
                status = 'cancelled',
                cancelled_at = NOW(),
                cancellation_reason = '$reason',
                cancelled_by = 'admin',
                updated_at = NOW()
            WHERE order_id = $orderId
        ";

        if (!mysqli_query($conn, $cancelSql)) {
            throw new Exception('Unable to cancel the order.');
        }

        mysqli_commit($conn);

        setFlashMessage(
            'success',
            'Order #' . $order['order_number'] .
            ' has been cancelled and stock has been restored.'
        );

    } catch (Exception $e) {

        mysqli_rollback($conn);

        error_log(
            'Admin order cancellation error: ' . $e->getMessage()
        );

        setFlashMessage(
            'error',
            $e->getMessage()
        );
    }

    redirect(
        ADMIN_URL . '/orders.php?action=view&id=' . $orderId
    );
}

if (isset($_GET['update_status']) && isset($_GET['id'])) {

    $orderId = (int)$_GET['id'];
    $newStatus = $_GET['status'] ?? '';

    if ($newStatus === 'cancelled') {

        setFlashMessage(
            'error',
            'Please use the cancellation form to cancel an order and provide a reason.'
        );

        redirect(
            ADMIN_URL . '/orders.php?action=view&id=' . $orderId
        );
    }

    /* Allow only valid normal statuses*/
    if (in_array($newStatus,['pending', 'processing', 'shipped', 'delivered'],true)) {

        $newStatus = mysqli_real_escape_string($conn,$newStatus);

        $updateSql = "UPDATE orders SET status = '$newStatus', updated_at = NOW() WHERE order_id = $orderId";

        mysqli_query($conn, $updateSql);

        /*Update payment status if delivered*/
        if ($newStatus === 'delivered') {

            $paymentSql = " UPDATE orders SET payment_status = 'paid' WHERE order_id = $orderId";

            mysqli_query($conn, $paymentSql);
        }

        setFlashMessage('success','Order status updated to ' .ucfirst($newStatus) .'!');
    }

    redirect(ADMIN_URL . '/orders.php');
}

// View single order

if ($action === 'view' && isset($_GET['id'])) {

    $orderId = intval($_GET['id']);

    // Get order details
    $orderSql = "SELECT o.*, u.first_name, u.last_name, u.email, u.phone, sa.full_name AS ship_name, sa.phone AS ship_phone, sa.address_line1 AS ship_line1, sa.address_line2 AS ship_line2, sa.city AS ship_city, sa.state AS ship_state, sa.postal_code AS ship_postal, sa.country AS ship_country
        FROM orders o
        JOIN users u 
            ON o.user_id = u.user_id
        LEFT JOIN addresses sa 
            ON o.shipping_address_id = sa.address_id
        WHERE o.order_id = $orderId
    ";

    $orderResult = mysqli_query($conn, $orderSql);

    $order = null;

    if ($orderResult) {
        $order = mysqli_fetch_assoc($orderResult);
    }

    // Check if order exists
    if (!$order) {

        setFlashMessage('error', 'Order not found.');

        redirect(ADMIN_URL . '/orders.php');
    }


    // Get order items
    $itemsSql = "SELECT  oi.*, p.slug, pi.image_path AS primary_image
        FROM order_items oi
        LEFT JOIN products p 
            ON oi.product_id = p.product_id
        LEFT JOIN product_images pi 
            ON p.product_id = pi.product_id
            AND pi.is_primary = 1
        WHERE oi.order_id = $orderId
    ";

    $itemsResult = mysqli_query($conn, $itemsSql);

    $orderItems = [];

    if ($itemsResult) {

        while ($row = mysqli_fetch_assoc($itemsResult)) {
            $orderItems[] = $row;
        }
    }


    // Get payment information
    $paymentSql = "SELECT * FROM payments WHERE order_id = $orderId
    ";

    $paymentResult = mysqli_query($conn, $paymentSql);

    $payment = null;

    if ($paymentResult) {
        $payment = mysqli_fetch_assoc($paymentResult);
    }


} else {
    // List orders

    $statusFilter = $_GET['status'] ?? '';

    $where = "WHERE 1=1";


    // Status filter
    if ($statusFilter && in_array($statusFilter, ['pending', 'processing', 'shipped', 'delivered', 'cancelled'])) {

        $statusFilter = mysqli_real_escape_string($conn, $statusFilter);

        $where .= " AND o.status = '$statusFilter'";
    }


    // Pagination
    $page = max(1, intval($_GET['page'] ?? 1)
    );


    // Get total orders
    $countSql = "SELECT COUNT(*) AS count FROM orders o $where";

    $countResult = mysqli_query($conn, $countSql);

    $countRow = mysqli_fetch_assoc($countResult);

    $total = $countRow['count'];


    // Calculate pages
    $totalPages = ceil($total / ORDERS_PER_PAGE);

    $offset = ($page - 1) * ORDERS_PER_PAGE;


    // Get orders
    $ordersSql = "SELECT o.*,u.first_name,u.last_name
        FROM orders o
        JOIN users u 
            ON o.user_id = u.user_id
        $where
        ORDER BY o.created_at DESC
        LIMIT $offset, " . ORDERS_PER_PAGE;


    $ordersResult = mysqli_query($conn,$ordersSql);

    $orders = [];

    if ($ordersResult) {

        while ($row = mysqli_fetch_assoc($ordersResult)) {
            $orders[] = $row;
        }
    }
}
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($action === 'view' && $order): ?>
<div class="content-header">
    <h2><i class="fas fa-shopping-cart"></i> Order #<?php echo htmlspecialchars($order['order_number']); ?></h2>
    <a href="orders.php" class="btn btn-small btn-outline"><i class="fas fa-arrow-left"></i> Back</a>
</div>

<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 25px;">
    <div>
        <div class="admin-table-wrapper" style="margin-bottom: 25px;">
            <div style="padding: 20px; border-bottom: 1px solid #f0f0f0;">
                <h3 style="font-size: 1.1rem; color: var(--color-dark-brown);">Order Items</h3>
            </div>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Qty</th>
                        <th>Unit Price</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orderItems as $item): ?>
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <img src="<?php echo ASSETS_URL; ?>/images/products/<?php echo $item['primary_image'] ?? 'placeholder.jpg'; ?>" 
                                     alt="" style="width: 40px; height: 40px; border-radius: 6px; object-fit: cover;">
                                <span><?php echo htmlspecialchars($item['product_name']); ?></span>
                            </div>
                        </td>
                        <td><?php echo $item['quantity']; ?></td>
                        <td><?php echo formatPrice($item['unit_price']); ?></td>
                        <td><strong><?php echo formatPrice($item['total_price']); ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="admin-table-wrapper" style="margin-bottom: 25px;">
            <div style="padding: 20px; border-bottom: 1px solid #f0f0f0;">
                <h3 style="font-size: 1.1rem; color: var(--color-dark-brown); margin: 0;">Update Status</h3>
            </div>

            <div style="padding: 20px;">
                <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                    <?php $statuses = ['pending', 'processing', 'shipped', 'delivered']; ?>
                    <?php foreach ($statuses as $status): ?>
                        <a href="orders.php?update_status=1&id=<?php echo $order['order_id']; ?>&status=<?php echo $status; ?>" class="btn btn-small <?php echo $order['status'] === $status ? 'btn-primary' : 'btn-outline'; ?>" <?php echo $order['status'] === $status ? 'style="pointer-events: none;"' : ''; ?>>
                            <?php echo ucfirst($status); ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php if (in_array(strtolower($order['status']), ['pending', 'processing'], true)): ?>
                    <div style="margin-top: 25px; padding-top: 20px; border-top: 1px solid #f0f0f0;">
                        <h4 style="margin: 0 0 8px 0; color: var(--color-dark-brown); font-size: 1rem;">Cancel Order</h4>
                        <p style="margin: 0 0 15px 0; color: var(--color-gray); font-size: 0.9rem;">Cancelling this order will restore the ordered product quantity to stock.</p>

                        <form method="POST" action="orders.php?action=view&id=<?php echo $order['order_id']; ?>" style="width: 100%;">
                            <input type="hidden" name="admin_cancel_order" value="1">
                            <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">

                            <div style="display: flex; flex-direction: column; gap: 10px; width: 100%;">
                                <textarea name="cancellation_reason" rows="3" required placeholder="Enter the reason for cancelling this order..." style="width: 100%; box-sizing: border-box; padding: 12px; border: 1px solid #ddd; border-radius: 8px; resize: vertical; font-family: inherit; font-size: 0.9rem;"></textarea>

                                <div>
                                    <button type="submit" class="btn btn-small" style="background: #dc3545; color: white; border: none; cursor: pointer;" onclick="return confirm('Are you sure you want to cancel this order? The product stock will be restored.');">
                                        <i class="fas fa-ban"></i> Cancel Order
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="admin-table-wrapper" style="margin-bottom: 25px;">
            <div style="padding: 20px; border-bottom: 1px solid #f0f0f0;">
                <h3 style="font-size: 1.1rem; color: var(--color-dark-brown);">Order Summary</h3>
            </div>
            <div style="padding: 20px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                    <span>Subtotal</span>
                    <span><?php echo formatPrice($order['total_amount']); ?></span>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                    <span>Shipping</span>
                    <span><?php echo formatPrice($order['shipping_amount']); ?></span>
                </div>
                <div style="display: flex; justify-content: space-between; padding-top: 10px; border-top: 2px solid #f0f0f0; font-weight: 700; font-size: 1.1rem;">
                    <span>Total</span>
                    <span><?php echo formatPrice($order['final_amount']); ?></span>
                </div>
            </div>
        </div>

        <div class="admin-table-wrapper" style="margin-bottom: 25px;">
            <div style="padding: 20px; border-bottom: 1px solid #f0f0f0;">
                <h3 style="font-size: 1.1rem; color: var(--color-dark-brown);">Customer</h3>

                <?php if (strtolower($order['status']) === 'cancelled'): ?>

                <div class="admin-table-wrapper" style="margin-bottom: 25px;">
                    <div style="padding: 20px; border-bottom: 1px solid #f0f0f0;">
                        <h3 style="font-size: 1.1rem; color: var(--color-dark-brown);">
                            <i class="fas fa-ban"></i> Cancellation Details
                        </h3>
                    </div>

                    <div style="padding: 20px;">

                        <div style="display: flex; justify-content: space-between; margin-bottom: 12px;">
                            <span style="font-weight: 600;">Cancelled On</span>
                            <span>
                                <?php
                                if (!empty($order['cancelled_at'])) {
                                    echo date('M d, Y h:i A', strtotime($order['cancelled_at']));
                                } else {
                                    echo 'N/A';
                                }
                                ?>
                            </span>
                        </div>

                        <div style="margin-bottom: 12px;">
                            <div style="font-weight: 600; margin-bottom: 6px;"> Cancellation Reason</div>

                            <div style=" background: #f9f9f9; padding: 12px; border-radius: 8px; color: var(--color-gray); line-height: 1.5;">
                                <?php
                                echo !empty($order['cancellation_reason'])
                                    ? htmlspecialchars( $order['cancellation_reason'], ENT_QUOTES, 'UTF-8'): 'No reason provided.';
                                ?>
                            </div>
                        </div>

                        <div style="display: flex; justify-content: space-between;">
                            <span style="font-weight: 600;">Cancelled By</span>
                            <span>
                                <?php
                                echo !empty($order['cancelled_by'])
                                    ? htmlspecialchars(
                                        ucfirst($order['cancelled_by']),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    )
                                    : 'N/A';
                                ?>
                            </span>
                        </div>

                    </div>
                </div>

                <?php endif; ?>
            </div>
            <div style="padding: 20px;">
                <p><strong><?php echo htmlspecialchars($order['first_name'] . ' ' . $order['last_name']); ?></strong></p>
                <p style="color: var(--color-gray); font-size: 0.9rem;"><?php echo htmlspecialchars($order['email']); ?></p>
                <p style="color: var(--color-gray); font-size: 0.9rem;"><?php echo htmlspecialchars($order['phone'] ?? 'N/A'); ?></p>
            </div>
        </div>

        <div class="admin-table-wrapper">
            <div style="padding: 20px; border-bottom: 1px solid #f0f0f0;">
                <h3 style="font-size: 1.1rem; color: var(--color-dark-brown);">Address</h3>
            </div>
            <div style="padding: 20px;">
                <p><strong><?php echo htmlspecialchars($order['ship_name']); ?></strong></p>
                <p><?php echo htmlspecialchars($order['ship_line1']); ?></p>
                <?php if ($order['ship_line2']): ?>
                <p><?php echo htmlspecialchars($order['ship_line2']); ?></p>
                <?php endif; ?>
                <p><?php echo htmlspecialchars($order['ship_city'] . ', ' . $order['ship_state'] . ' - ' . $order['ship_postal']); ?></p>
                <p><?php echo htmlspecialchars($order['ship_country']); ?></p>
                <p style="margin-top: 10px;"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($order['ship_phone']); ?></p>
            </div>
        </div>
    </div>
</div>

<?php else: ?>
<div class="content-header">
    <h2><i class="fas fa-shopping-cart"></i> Orders</h2>
    <div style="display: flex; gap: 10px;">
        <a href="orders.php" class="btn btn-small <?php echo !$statusFilter ? 'btn-primary' : 'btn-outline'; ?>">All</a>
        <?php foreach (['pending', 'processing', 'shipped', 'delivered', 'cancelled'] as $s): ?>
        <a href="orders.php?status=<?php echo $s; ?>" class="btn btn-small <?php echo $statusFilter === $s ? 'btn-primary' : 'btn-outline'; ?>">
            <?php echo ucfirst($s); ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>

<div class="admin-table-wrapper">
    <table class="admin-table">
        <thead>
            <tr>
                <th>Order #</th>
                <th>Customer</th>
                <th>Items</th>
                <th>Total</th>
                <th>Status</th>
                <th>Payment</th>
                <th>Date</th>
                <th>Actions</th>
            </tr>
        </thead>

        <tbody>

            <?php foreach ($orders as $order):

                $orderId = (int)$order['order_id'];

                $itemCountSql = "SELECT COUNT(*) AS count FROM order_items WHERE order_id = $orderId";

                $itemCountResult = mysqli_query($conn, $itemCountSql);

                $itemCount = 0;

                if ($itemCountResult) {
                    $itemCountRow = mysqli_fetch_assoc($itemCountResult);
                    $itemCount = (int)$itemCountRow['count'];
                }

            ?>
            <tr>
                <td>
                    <strong>
                        <?php echo htmlspecialchars($order['order_number']); ?>
                    </strong>
                </td>

                <td>
                    <?php echo htmlspecialchars($order['first_name'] . ' ' . $order['last_name']); ?>
                </td>

                <td>
                    <?php echo $itemCount; ?>
                    item<?php echo $itemCount !== 1 ? 's' : ''; ?>
                </td>

                <td>
                    <strong><?php echo formatPrice($order['final_amount']); ?></strong>
                </td>

                <td>
                    <span class="status-badge <?php echo htmlspecialchars($order['status']); ?>">
                        <?php echo ucfirst(htmlspecialchars($order['status'])); ?>
                    </span>
                </td>

                <td>
                    <span class="status-badge <?php echo htmlspecialchars($order['payment_status']); ?>">
                        <?php echo ucfirst(htmlspecialchars($order['payment_status'])); ?>
                    </span>
                </td>

                <td>
                    <?php echo date('M d, Y', strtotime($order['created_at'])); ?>
                </td>

                <td>

                    <div class="table-actions">

                        <a href="orders.php?action=view&id=<?php echo $order['order_id']; ?>"
                           class="view-btn"
                           title="View">

                            <i class="fas fa-eye"></i>

                        </a>

                    </div>

                </td>

            </tr>

            <?php endforeach; ?>

        </tbody>

    </table>

</div>

<?php if ($totalPages > 1): ?>
<div class="pagination">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
    <a href="?page=<?php echo $i; ?>&status=<?php echo $statusFilter; ?>" class="<?php echo $i === $page ? 'current' : ''; ?>"><?php echo $i; ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
