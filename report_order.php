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

// Функция для экспорта в Excel
function exportOrdersToExcel($date_from, $date_to, $mysqli) {
    try {
        // Получаем данные за период
        $query = "SELECT 
                    DATE(created_at) as order_date,
                    COUNT(*) as orders_count,
                    SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as new_orders,
                    SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as completed_orders
                  FROM orders
                  WHERE DATE(created_at) BETWEEN ? AND ?
                  GROUP BY DATE(created_at)
                  ORDER BY order_date DESC";
        
        $stmt = $mysqli->prepare($query);
        $stmt->bind_param("ss", $date_from, $date_to);
        $stmt->execute();
        $result = $stmt->get_result();
        $daily_stats = $result->fetch_all(MYSQLI_ASSOC);
        
        // Получаем все заказы за период
        $orders_query = "SELECT 
                            id,
                            name,
                            email,
                            phone,
                            mess,
                            created_at,
                            status
                        FROM orders
                        WHERE DATE(created_at) BETWEEN ? AND ?
                        ORDER BY created_at DESC";
        
        $stmt = $mysqli->prepare($orders_query);
        $stmt->bind_param("ss", $date_from, $date_to);
        $stmt->execute();
        $result = $stmt->get_result();
        $orders = $result->fetch_all(MYSQLI_ASSOC);
        
        // Вычисляем итоги
        $total_orders = count($orders);
        $total_new = 0;
        $total_completed = 0;
        
        foreach ($orders as $order) {
            if ($order['status'] == 0) $total_new++;
            else $total_completed++;
        }
        
        // Устанавливаем заголовки для скачивания
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="orders_report_' . $date_from . '_to_' . $date_to . '.xls"');
        header('Cache-Control: max-age=0');
        
        echo '<html>';
        echo '<head>';
        echo '<meta charset="UTF-8">';
        echo '<style>';
        echo 'th { background-color: #667eea; color: white; padding: 8px; }';
        echo 'td { padding: 6px; border-bottom: 1px solid #ddd; }';
        echo '.total { font-weight: bold; background-color: #e0e0e0; }';
        echo '.title { font-size: 16px; font-weight: bold; text-align: center; padding: 10px; }';
        echo '.date-info { text-align: center; padding: 5px; color: #666; }';
        echo '.status-new { color: #856404; }';
        echo '.status-completed { color: #155724; }';
        echo '</style>';
        echo '</head>';
        echo '<body>';
        
        // Заголовок отчета
        echo '<div class="title">📦 ОТЧЕТ ПО ЗАКАЗАМ ЗА ПЕРИОД: ' . $date_from . ' - ' . $date_to . '</div>';
        echo '<div class="date-info">Дата формирования: ' . date('Y-m-d H:i:s') . '</div>';
        echo '<hr>';
        
        // 1. Сводка по дням
        echo '<h3>📊 Статистика по дням</h3>';
        echo '<table border="1" cellpadding="5" cellspacing="0" width="100%">';
        echo '<thead>';
        echo '<tr>';
        echo '<th>Дата</th>';
        echo '<th>Всего заказов</th>';
        echo '<th>Новые</th>';
        echo '<th>Завершено</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';
        
        if (!empty($daily_stats)) {
            foreach ($daily_stats as $stat) {
                echo '<tr>';
                echo '<td>' . $stat['order_date'] . '</td>';
                echo '<td align="right">' . number_format($stat['orders_count']) . '</td>';
                echo '<td align="right">' . number_format($stat['new_orders']) . '</td>';
                echo '<td align="right">' . number_format($stat['completed_orders']) . '</td>';
                echo '</tr>';
            }
            
            // Итоги
            echo '<tr class="total">';
            echo '<td><strong>Итого:</strong></td>';
            echo '<td align="right"><strong>' . number_format($total_orders) . '</strong></td>';
            echo '<td align="right"><strong>' . number_format($total_new) . '</strong></td>';
            echo '<td align="right"><strong>' . number_format($total_completed) . '</strong></td>';
            echo '</tr>';
        } else {
            echo '<tr><td colspan="4" align="center">Нет данных за выбранный период</td></tr>';
        }
        
        echo '</tbody>';
        echo '</table>';
        
        echo '<br><br>';
        
        // 2. Детальный список заказов
        echo '<h3>📋 Детальный список заказов</h3>';
        echo '<table border="1" cellpadding="5" cellspacing="0" width="100%">';
        echo '<thead>';
        echo '<tr>';
        echo '<th>ID</th>';
        echo '<th>Дата</th>';
        echo '<th>Имя</th>';
        echo '<th>Email</th>';
        echo '<th>Телефон</th>';
        echo '<th>Сообщение</th>';
        echo '<th>Статус</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';
        
        if (!empty($orders)) {
            foreach ($orders as $order) {
                $status_text = $order['status'] == 0 ? '🟡 Новый' : '🟢 Завершен';
                $status_class = $order['status'] == 0 ? 'status-new' : 'status-completed';
                
                echo '<tr>';
                echo '<td>#' . $order['id'] . '</td>';
                echo '<td>' . date('d.m.Y H:i', strtotime($order['created_at'])) . '</td>';
                echo '<td>' . htmlspecialchars($order['name']) . '</td>';
                echo '<td>' . htmlspecialchars($order['email']) . '</td>';
                echo '<td>' . htmlspecialchars($order['phone']) . '</td>';
                echo '<td>' . htmlspecialchars($order['mess'] ?? '-') . '</td>';
                echo '<td class="' . $status_class . '">' . $status_text . '</td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="7" align="center">Нет заказов за выбранный период</td></tr>';
        }
        
        echo '</tbody>';
        echo '</table>';
        
        echo '<br><br>';
        echo '<hr>';
        echo '<p><em>Сгенерировано автоматически системой 7company</em></p>';
        
        echo '</body>';
        echo '</html>';
        
        exit;
        
    } catch (Exception $e) {
        error_log("Export error: " . $e->getMessage());
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="error_report_' . $date_from . '_to_' . $date_to . '.xls"');
        echo '<html><body>';
        echo '<h3>Ошибка при формировании отчета</h3>';
        echo '<p>' . $e->getMessage() . '</p>';
        echo '</body></html>';
        exit;
    }
}

// Проверяем экспорт
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    $date_from = isset($_GET['date_from']) && !empty($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
    $date_to = isset($_GET['date_to']) && !empty($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
    exportOrdersToExcel($date_from, $date_to, $mysqli);
    exit;
}

// Получаем минимальную и максимальную дату из БД
$dates_query = "SELECT MIN(DATE(created_at)) as min_date, MAX(DATE(created_at)) as max_date FROM orders";
$dates_result = $mysqli->query($dates_query);
$date_range = $dates_result->fetch_assoc();
$dates_result->free();

$min_date_db = $date_range['min_date'] ?? date('Y-m-d');
$max_date_db = $date_range['max_date'] ?? date('Y-m-d');

$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : $min_date_db;
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : $max_date_db;

// Получаем статистику по дням
$daily_query = "SELECT 
                    DATE(created_at) as order_date,
                    COUNT(*) as orders_count,
                    SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as new_orders,
                    SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as completed_orders
                FROM orders
                WHERE DATE(created_at) BETWEEN ? AND ?
                GROUP BY DATE(created_at)
                ORDER BY order_date DESC";

$stmt = $mysqli->prepare($daily_query);
$stmt->bind_param("ss", $date_from, $date_to);
$stmt->execute();
$result = $stmt->get_result();
$daily_stats = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Получаем все заказы за период
$orders_query = "SELECT 
                    id,
                    name,
                    email,
                    phone,
                    mess,
                    created_at,
                    status
                FROM orders
                WHERE DATE(created_at) BETWEEN ? AND ?
                ORDER BY created_at DESC";

$stmt = $mysqli->prepare($orders_query);
$stmt->bind_param("ss", $date_from, $date_to);
$stmt->execute();
$result = $stmt->get_result();
$orders = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Итоги
$total_orders = count($orders);
$total_new = 0;
$total_completed = 0;

foreach ($orders as $order) {
    if ($order['status'] == 0) $total_new++;
    else $total_completed++;
}

// Данные для графиков
$chart_data = [
    'daily' => [
        'labels' => array_column($daily_stats, 'order_date'),
        'total' => array_column($daily_stats, 'orders_count'),
        'new' => array_column($daily_stats, 'new_orders'),
        'completed' => array_column($daily_stats, 'completed_orders')
    ],
    'status' => [
        'labels' => ['Новые', 'Завершенные'],
        'data' => [$total_new, $total_completed]
    ]
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Отчет по заказам - Админ панель</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx/dist/xlsx.full.min.js"></script>
    <link rel="stylesheet" href="cs/admin.css">
    <style>
        .report-container {
            padding: 20px;
        }
        
        .filters {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            color: white;
        }
        
        .filter-form {
            display: flex;
            gap: 20px;
            align-items: flex-end;
            flex-wrap: wrap;
        }
        
        .filter-form div {
            flex: 1;
            min-width: 200px;
        }
        
        .filter-form label {
            display: block;
            margin-bottom: 5px;
            font-size: 14px;
        }
        
        .filter-form input {
            width: 100%;
            padding: 10px;
            border: none;
            border-radius: 5px;
            background: rgba(255,255,255,0.9);
        }
        
        .filter-form button {
            padding: 10px 30px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
            height: 40px;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: white;
            color: #667eea;
        }
        
        .btn-success {
            background: #4CAF50;
            color: white;
        }
        
        .btn-excel {
            background: #28a745;
            color: white;
        }
        
        .btn-excel:hover {
            background: #218838;
        }
        
        .date-hint {
            font-size: 11px;
            margin-top: 5px;
            color: #ffd700;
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
            border-radius: 10px;
            border: 1px solid var(--border);
            transition: transform 0.3s;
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
        
        .stat-card.total { border-left: 4px solid #667eea; }
        .stat-card.new { border-left: 4px solid #ffc107; }
        .stat-card.completed { border-left: 4px solid #28a745; }
        
        .reports-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .report-card {
            background: var(--bg-secondary);
            padding: 20px;
            border-radius: 10px;
            border: 1px solid var(--border);
        }
        
        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .report-header h2 {
            font-size: 18px;
            color: var(--text-primary);
        }
        
        .btn-group {
            display: flex;
            gap: 5px;
        }
        
        .btn-group button {
            padding: 5px 10px;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-size: 12px;
            transition: all 0.2s;
        }
        
        .btn-excel-small { background: #4CAF50; color: white; }
        .btn-csv { background: #2196F3; color: white; }
        .btn-png { background: #FF9800; color: white; }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #667eea;
            color: white;
            padding: 10px;
            text-align: left;
            font-size: 14px;
        }
        
        td {
            padding: 8px 10px;
            border-bottom: 1px solid var(--border);
            color: var(--text-primary);
        }
        
        tfoot {
            font-weight: bold;
            background: var(--bg-hover);
        }
        
        .charts-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        .chart-container {
            background: var(--bg-secondary);
            padding: 20px;
            border-radius: 10px;
            border: 1px solid var(--border);
        }
        
        .chart-container h3 {
            text-align: center;
            margin-bottom: 20px;
            color: var(--text-primary);
        }
        
        canvas {
            width: 100% !important;
            height: 300px !important;
        }
        
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .no-data { padding: 20px; text-align: center; color: var(--text-muted); }
        
        .status-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 500;
        }
        
        .status-new {
            background: #ffd966;
            color: #856404;
        }
        
        .status-completed {
            background: #c3e6cb;
            color: #155724;
        }
        
        .message-preview {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: var(--text-muted);
            font-size: 12px;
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
        </aside>
        
        <main class="main-content">
            <div class="report-container">
                <div class="filters">
                    <h3 style="margin-bottom: 15px;">📅 Фильтр по дате</h3>
                    <form method="GET" class="filter-form" id="filterForm">
                        <div>
                            <label>Дата с:</label>
                            <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
                            <div class="date-hint">Мин: <?= $min_date_db ?></div>
                        </div>
                        <div>
                            <label>Дата по:</label>
                            <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
                            <div class="date-hint">Макс: <?= $max_date_db ?></div>
                        </div>
                        <button type="submit" class="btn-primary">🔍 Применить</button>
                        <button type="button" onclick="resetDates()" class="btn-success">↺ Сброс</button>
                        <button type="button" onclick="exportToExcel()" class="btn-excel">📥 Excel отчет</button>
                    </form>
                </div>
                
                <!-- Карточки статистики -->
                <div class="stats-cards">
                    <div class="stat-card total">
                        <h3>📦 Всего заказов</h3>
                        <div class="stat-number"><?= number_format($total_orders) ?></div>
                    </div>
                    <div class="stat-card new">
                        <h3>🟡 Новые</h3>
                        <div class="stat-number"><?= number_format($total_new) ?></div>
                    </div>
                    <div class="stat-card completed">
                        <h3>🟢 Завершенные</h3>
                        <div class="stat-number"><?= number_format($total_completed) ?></div>
                    </div>
                </div>
                
                <!-- Таблицы отчетов -->
                <div class="reports-grid">
                    <div class="report-card">
                        <div class="report-header">
                            <h2>📊 Статистика по дням</h2>
                            <div class="btn-group">
                                <button onclick="exportTableToExcel('dailyStatsTable', 'daily_stats')" class="btn-excel-small">Excel</button>
                                <button onclick="exportTableToCSV('dailyStatsTable', 'daily_stats')" class="btn-csv">CSV</button>
                            </div>
                        </div>
                        <table id="dailyStatsTable">
                            <thead>
                                <tr>
                                    <th>Дата</th>
                                    <th class="text-right">Всего</th>
                                    <th class="text-right">Новые</th>
                                    <th class="text-right">Завершено</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($daily_stats)): ?>
                                    <?php foreach ($daily_stats as $stat): ?>
                                    <tr>
                                        <td><?= date('d.m.Y', strtotime($stat['order_date'])) ?></td>
                                        <td class="text-right"><?= number_format($stat['orders_count']) ?></td>
                                        <td class="text-right"><?= number_format($stat['new_orders']) ?></td>
                                        <td class="text-right"><?= number_format($stat['completed_orders']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="no-data">
                                            Нет данных за период <?= $date_from ?> - <?= $date_to ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                            <?php if (!empty($daily_stats)): ?>
                            <tfoot>
                                <tr>
                                    <th>Итого:</th>
                                    <th class="text-right"><?= number_format($total_orders) ?></th>
                                    <th class="text-right"><?= number_format($total_new) ?></th>
                                    <th class="text-right"><?= number_format($total_completed) ?></th>
                                </tr>
                            </tfoot>
                            <?php endif; ?>
                        </table>
                    </div>
                    
                    <div class="report-card">
                        <div class="report-header">
                            <h2>📋 Последние заказы</h2>
                            <div class="btn-group">
                                <button onclick="exportTableToExcel('ordersListTable', 'orders_list')" class="btn-excel-small">Excel</button>
                                <button onclick="exportTableToCSV('ordersListTable', 'orders_list')" class="btn-csv">CSV</button>
                            </div>
                        </div>
                        <table id="ordersListTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Дата</th>
                                    <th>Имя</th>
                                    <th>Email</th>
                                    <th>Статус</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($orders)): ?>
                                    <?php 
                                    $display_orders = array_slice($orders, 0, 10);
                                    foreach ($display_orders as $order): 
                                    ?>
                                    <tr>
                                        <td>#<?= $order['id'] ?></td>
                                        <td><?= date('d.m.Y H:i', strtotime($order['created_at'])) ?></td>
                                        <td><?= htmlspecialchars($order['name']) ?></td>
                                        <td><?= htmlspecialchars($order['email']) ?></td>
                                        <td>
                                            <span class="status-badge <?= $order['status'] == 0 ? 'status-new' : 'status-completed' ?>">
                                                <?= $order['status'] == 0 ? '🟡 Новый' : '🟢 Завершен' ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="no-data">Нет заказов</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Графики -->
                <div class="charts-grid">
                    <div class="chart-container">
                        <h3>📈 Динамика заказов по дням</h3>
                        <div style="text-align: right; margin-bottom: 10px;">
                            <button onclick="exportChartToPNG('dailyChart')" class="btn-png">📸 PNG</button>
                            <button onclick="exportChartData('daily')" class="btn-csv">📊 Данные</button>
                        </div>
                        <canvas id="dailyChart"></canvas>
                    </div>
                    
                    <div class="chart-container">
                        <h3>🥧 Распределение по статусам</h3>
                        <div style="text-align: right; margin-bottom: 10px;">
                            <button onclick="exportChartToPNG('statusChart')" class="btn-png">📸 PNG</button>
                            <button onclick="exportChartData('status')" class="btn-csv">📊 Данные</button>
                        </div>
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        const chartData = <?= json_encode($chart_data) ?>;
        
        document.getElementById('filterForm').addEventListener('submit', function(e) {
            let dateFrom = new Date(this.date_from.value);
            let dateTo = new Date(this.date_to.value);
            
            if (dateFrom > dateTo) {
                e.preventDefault();
                alert('❌ Дата "с" не может быть позже даты "по"');
            }
        });
        
        function resetDates() {
            window.location.href = 'report_orders.php';
        }
        
        function exportToExcel() {
            const date_from = document.querySelector('input[name="date_from"]').value;
            const date_to = document.querySelector('input[name="date_to"]').value;
            window.location.href = 'report_orders.php?export=excel&date_from=' + date_from + '&date_to=' + date_to;
        }
        
        window.addEventListener('load', function() {
            // График динамики
            if (chartData.daily.labels.length) {
                new Chart(document.getElementById('dailyChart'), {
                    type: 'line',
                    data: {
                        labels: chartData.daily.labels.map(d => {
                            let parts = d.split('-');
                            return parts[2] + '.' + parts[1];
                        }),
                        datasets: [
                            {
                                label: 'Всего заказов',
                                data: chartData.daily.total,
                                borderColor: '#667eea',
                                backgroundColor: 'rgba(102, 126, 234, 0.1)',
                                tension: 0.4,
                                fill: true
                            },
                            {
                                label: 'Новые',
                                data: chartData.daily.new,
                                borderColor: '#ffc107',
                                backgroundColor: 'rgba(255, 193, 7, 0.1)',
                                tension: 0.4,
                                fill: true
                            },
                            {
                                label: 'Завершенные',
                                data: chartData.daily.completed,
                                borderColor: '#28a745',
                                backgroundColor: 'rgba(40, 167, 69, 0.1)',
                                tension: 0.4,
                                fill: true
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }
            
            // Круговая диаграмма статусов
            if (chartData.status.data.some(v => v > 0)) {
                new Chart(document.getElementById('statusChart'), {
                    type: 'doughnut',
                    data: {
                        labels: chartData.status.labels,
                        datasets: [{
                            data: chartData.status.data,
                            backgroundColor: ['#ffc107', '#28a745'],
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        let label = context.label || '';
                                        let value = context.raw || 0;
                                        let total = context.dataset.data.reduce((a, b) => a + b, 0);
                                        let percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                                        return `${label}: ${value} (${percentage}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
            }
        });
        
        function exportTableToExcel(tableId, filename) {
            let table = document.getElementById(tableId);
            if (!table || table.querySelector('.no-data')) {
                alert('❌ Нет данных для экспорта');
                return;
            }
            let wb = XLSX.utils.table_to_book(table, {sheet: "Отчет"});
            XLSX.writeFile(wb, filename + '_' + new Date().toISOString().slice(0,10) + '.xlsx');
        }
        
        function exportTableToCSV(tableId, filename) {
            let table = document.getElementById(tableId);
            if (!table || table.querySelector('.no-data')) {
                alert('❌ Нет данных для экспорта');
                return;
            }
            let rows = table.querySelectorAll('tr');
            let csv = [];
            rows.forEach(row => {
                let cols = row.querySelectorAll('td, th');
                let rowData = Array.from(cols).map(col => '"' + String(col.innerText).replace(/"/g, '""') + '"');
                csv.push(rowData.join(','));
            });
            let blob = new Blob(['\uFEFF' + csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
            let link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = filename + '_' + new Date().toISOString().slice(0,10) + '.csv';
            link.click();
        }
        
        function exportChartToPNG(chartId) {
            let canvas = document.getElementById(chartId);
            if (!canvas) return;
            let link = document.createElement('a');
            link.download = chartId + '_' + new Date().toISOString().slice(0,10) + '.png';
            link.href = canvas.toDataURL('image/png');
            link.click();
        }
        
        function exportChartData(type) {
            if (type === 'daily') {
                if (!chartData.daily.labels.length) {
                    alert('❌ Нет данных для экспорта');
                    return;
                }
                let csv = 'Дата,Всего заказов,Новые,Завершенные\n';
                for (let i = 0; i < chartData.daily.labels.length; i++) {
                    csv += `${chartData.daily.labels[i]},${chartData.daily.total[i]},${chartData.daily.new[i]},${chartData.daily.completed[i]}\n`;
                }
                let blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
                let link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = 'daily_stats_' + new Date().toISOString().slice(0,10) + '.csv';
                link.click();
            } else if (type === 'status') {
                if (!chartData.status.data.some(v => v > 0)) {
                    alert('❌ Нет данных для экспорта');
                    return;
                }
                let csv = 'Статус,Количество\n';
                csv += `Новые,${chartData.status.data[0]}\n`;
                csv += `Завершенные,${chartData.status.data[1]}\n`;
                let blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
                let link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = 'status_stats_' + new Date().toISOString().slice(0,10) + '.csv';
                link.click();
            }
        }
    </script>
</body>
</html>