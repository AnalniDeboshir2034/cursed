<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

require_once 'includes/config.php';

if (!$mysqli || $mysqli->connect_error) {
    die("❌ Нет соединения с БД");
}

if (!isset($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit();
}

// Обработка изменения статуса
if (isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $status = intval($_POST['status']);
    
    $stmt = $mysqli->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->bind_param("ii", $status, $order_id);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "Статус заказа #$order_id обновлен";
    } else {
        $_SESSION['error'] = "Ошибка обновления: " . $mysqli->error;
    }
    $stmt->close();
    header('Location: orders.php');
    exit();
}

// Обработка удаления
if (isset($_GET['delete'])) {
    $order_id = intval($_GET['delete']);
    
    $stmt = $mysqli->prepare("DELETE FROM orders WHERE id = ?");
    $stmt->bind_param("i", $order_id);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "Заказ #$order_id удален";
    } else {
        $_SESSION['error'] = "Ошибка удаления: " . $mysqli->error;
    }
    $stmt->close();
    header('Location: orders.php');
    exit();
}

// Получение всех заказов
$result = $mysqli->query("SELECT * FROM orders ORDER BY created_at DESC, id DESC");
if (!$result) {
    die("❌ Ошибка SQL: " . $mysqli->error);
}

$orders = array();
while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}
$result->free();

// Статистика по заказам
$stats_result = $mysqli->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as new,
    SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as completed
    FROM orders");
$stats = $stats_result->fetch_assoc();
$stats_result->free();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Заказы - Админ панель</title>
    <link rel="stylesheet" href="cs/admin.css">
    <style>
        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
            text-align: center;
            min-width: 100px;
        }
        
        .status-new {
            background: #ffd966;
            color: #856404;
            border: 1px solid #e0a800;
        }
        
        .status-completed {
            background: #c3e6cb;
            color: #155724;
            border: 1px solid #8fbc8f;
        }
        
        .status-form {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .status-select {
            padding: 6px 12px;
            border-radius: 20px;
            border: 1px solid var(--border);
            background: var(--bg-secondary);
            color: var(--text-primary);
            font-size: 13px;
            cursor: pointer;
            width: 130px;
        }
        
        .status-select option[value="0"] {
            background: #ffd966;
            color: #856404;
        }
        
        .status-select option[value="1"] {
            background: #c3e6cb;
            color: #155724;
        }
        
        .status-update-btn {
            padding: 6px 12px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 20px;
            cursor: pointer;
            font-size: 13px;
            transition: all 0.2s;
        }
        
        .status-update-btn:hover {
            background: var(--primary-dark);
            transform: scale(1.05);
        }
        
        .message-preview {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: var(--text-muted);
            font-size: 13px;
        }
        
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: var(--bg-secondary);
            padding: 20px;
            border-radius: 12px;
            border: 1px solid var(--border);
            transition: transform 0.2s;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
        }
        
        .stat-card h3 {
            font-size: 14px;
            color: var(--text-muted);
            margin-bottom: 10px;
        }
        
        .stat-card .stat-number {
            font-size: 32px;
            font-weight: 600;
            color: var(--text-primary);
        }
        
        .stat-card.total { border-left: 4px solid #6c757d; }
        .stat-card.new { border-left: 4px solid #ffc107; }
        .stat-card.completed { border-left: 4px solid #28a745; }
        
        @media (max-width: 768px) {
            .stats-cards {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <aside class="sidebar">
            <div class="sidebar-header">
                <h1>📊 Админ панель</h1>
                <p style="color: var(--text-muted); font-size: 12px; margin-top: 5px;">Управление сайтом</p>
            </div>
            
          <nav class="nav-links">
                <a href="adminpanel.php" class="active">📋 Все записи</a>
                <a href="add.php">➕ Добавить запись</a>
                <a href="content_editor.php">📝 Наполнение сайта</a>
                <a href="orders.php">📦Заказы</a>
                <a href="report_order.php">📝Отчет заказов</a>
                <a href="report_view.php">📝Отчет просмотров</a>
                <a href="logout.php" style="color: #f85149;">🚪 Выйти</a>
            </nav>
            
            <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid var(--border);">
                <h3 style="font-size: 12px; color: var(--text-muted); margin-bottom: 10px;">СТАТИСТИКА ЗАКАЗОВ</h3>
                <div style="font-size: 14px;">
                    <div style="margin-bottom: 10px; display: flex; justify-content: space-between;">
                        <span style="color: var(--text-muted);">Всего:</span>
                        <span style="color: var(--primary); font-weight: 600;"><?php echo $stats['total']; ?></span>
                    </div>
                    <div style="margin-bottom: 10px; display: flex; justify-content: space-between;">
                        <span style="color: var(--text-muted);">🟡 Новые:</span>
                        <span style="color: #ffc107; font-weight: 600;"><?php echo $stats['new']; ?></span>
                    </div>
                    <div style="margin-bottom: 10px; display: flex; justify-content: space-between;">
                        <span style="color: var(--text-muted);">🟢 Завершено:</span>
                        <span style="color: #28a745; font-weight: 600;"><?php echo $stats['completed']; ?></span>
                    </div>
                </div>
            </div>
        </aside>
        
        <main class="main-content">
            <div class="header">
                <h1>📦 Заказы с сайта</h1>
            </div>
            
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    ✅ <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-error">
                    ❌ <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>
            
            <!-- Статистика карточками -->
            <div class="stats-cards">
                <div class="stat-card total">
                    <h3>📊 Всего заказов</h3>
                    <div class="stat-number"><?php echo $stats['total']; ?></div>
                </div>
                <div class="stat-card new">
                    <h3>🟡 Новые</h3>
                    <div class="stat-number"><?php echo $stats['new']; ?></div>
                </div>
                <div class="stat-card completed">
                    <h3>🟢 Завершено</h3>
                    <div class="stat-number"><?php echo $stats['completed']; ?></div>
                </div>
            </div>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Дата</th>
                            <th>Имя</th>
                            <th>Email</th>
                            <th>Телефон</th>
                            <th>Сообщение</th>
                            <th>Статус</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 40px; color: var(--text-muted);">
                                📭 Заказов пока нет
                            </td>
                        </tr>
                        <?php endif; ?>
                        
                        <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><strong>#<?php echo $order['id']; ?></strong></td>
                            <td><?php echo date('d.m.Y H:i', strtotime($order['created_at'])); ?></td>
                            <td><?php echo htmlspecialchars($order['name']); ?></td>
                            <td>
                                <a href="mailto:<?php echo htmlspecialchars($order['email']); ?>" style="color: var(--primary); text-decoration: none;">
                                    <?php echo htmlspecialchars($order['email']); ?>
                                </a>
                            </td>
                            <td>
                                <a href="tel:<?php echo htmlspecialchars($order['phone']); ?>" style="color: var(--primary); text-decoration: none;">
                                    <?php echo htmlspecialchars($order['phone']); ?>
                                </a>
                            </td>
                            <td>
                                <?php if (!empty($order['mess'])): ?>
                                <div class="message-preview" title="<?php echo htmlspecialchars($order['mess']); ?>">
                                    <?php echo htmlspecialchars(mb_substr($order['mess'], 0, 50)) . (mb_strlen($order['mess']) > 50 ? '...' : ''); ?>
                                </div>
                                <?php else: ?>
                                <span style="color: var(--text-muted);">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="POST" class="status-form">
                                    <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                    <select name="status" class="status-select" style="background: <?php echo $order['status'] == 0 ? '#ffd966' : '#c3e6cb'; ?>; color: <?php echo $order['status'] == 0 ? '#856404' : '#155724'; ?>;">
                                        <option value="0" <?php echo $order['status'] == 0 ? 'selected' : ''; ?> style="background: #ffd966; color: #856404;">🟡 Новый</option>
                                        <option value="1" <?php echo $order['status'] == 1 ? 'selected' : ''; ?> style="background: #c3e6cb; color: #155724;">🟢 Завершен</option>
                                    </select>
                                    <button type="submit" name="update_status" class="status-update-btn">✓</button>
                                </form>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="tel:<?php echo htmlspecialchars($order['phone']); ?>" class="action-btn" title="Позвонить">📞</a>
                                    <a href="mailto:<?php echo htmlspecialchars($order['email']); ?>" class="action-btn" title="Написать">✉️</a>
                                    <a href="?delete=<?php echo $order['id']; ?>" 
                                       class="action-btn" 
                                       title="Удалить"
                                       onclick="return confirm('Удалить заказ #<?php echo $order['id']; ?>?\nИмя: <?php echo htmlspecialchars(addslashes($order['name'])); ?>\nТелефон: <?php echo htmlspecialchars(addslashes($order['phone'])); ?>')">🗑️</a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</body>
</html>