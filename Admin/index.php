<?php
    // Admin/index.php
    require_once __DIR__ . '/../config/auth.php';
    require_once __DIR__ . '/../config/database.php';

    // Get current admin info
    $admin = getCurrentAdmin();

    // Handle AJAX requests
    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        
        $action = $_GET['action'] ?? '';
        
        // Get dashboard stats
        if ($action === 'get_stats') {
            try {
                // Total transaksi
                $totalQuery = "SELECT COUNT(*) as total FROM orders";
                $totalStmt = $pdo->query($totalQuery);
                $totalTransactions = $totalStmt->fetch()['total'];

                // Pending (waiting_payment)
                $pendingQuery = "SELECT COUNT(*) as total FROM orders WHERE status = 'waiting_payment'";
                $pendingStmt = $pdo->query($pendingQuery);
                $pendingCount = $pendingStmt->fetch()['total'];

                // Review (checking - sudah upload bukti)
                $reviewQuery = "SELECT COUNT(*) as total FROM orders WHERE status = 'checking'";
                $reviewStmt = $pdo->query($reviewQuery);
                $reviewCount = $reviewStmt->fetch()['total'];

                // Completed (success)
                $completedQuery = "SELECT COUNT(*) as total FROM orders WHERE status = 'success'";
                $completedStmt = $pdo->query($completedQuery);
                $completedCount = $completedStmt->fetch()['total'];

                echo json_encode([
                    'success' => true,
                    'data' => [
                        'total' => $totalTransactions,
                        'pending' => $pendingCount,
                        'review' => $reviewCount,
                        'completed' => $completedCount
                    ]
                ]);
            } catch (PDOException $e) {
                error_log($e->getMessage());
                echo json_encode([
                    'success' => false,
                    'message' => 'Gagal memuat statistik'
                ]);
            }
            exit;
        }
        
        // Get recent transactions (yang perlu dicek)
        if ($action === 'get_recent') {
            try {
                $query = "
                    SELECT 
                        o.*,
                        u.name as customer_name,
                        u.email as customer_email,
                        u.phone as customer_phone,
                        p.name as product_name,
                        pm.name as payment_method,
                        pp.image as payment_proof
                    FROM orders o
                    LEFT JOIN users u ON o.user_id = u.id
                    LEFT JOIN products p ON o.product_id = p.id
                    LEFT JOIN payment_methods pm ON o.payment_method_id = pm.id
                    LEFT JOIN payment_proofs pp ON o.id = pp.order_id
                    WHERE o.status = 'checking'
                    ORDER BY o.created_at DESC
                    LIMIT 10
                ";
                
                $stmt = $pdo->query($query);
                $transactions = $stmt->fetchAll();
                
                echo json_encode([
                    'success' => true,
                    'data' => $transactions
                ]);
            } catch (PDOException $e) {
                error_log($e->getMessage());
                echo json_encode([
                    'success' => false,
                    'message' => 'Gagal memuat data transaksi'
                ]);
            }
            exit;
        }

        // Get transaction detail
        if ($action === 'get_detail' && isset($_GET['id'])) {
            try {
                $stmt = $pdo->prepare("
                    SELECT 
                        o.*,
                        u.name as customer_name,
                        u.email as customer_email,
                        u.phone as customer_phone,
                        p.name as product_name,
                        pm.name as payment_method,
                        pm.image as payment_logo,
                        pp.image as payment_proof,
                        pp.note as payment_note,
                        pp.uploaded_at as payment_uploaded_at
                    FROM orders o
                    LEFT JOIN users u ON o.user_id = u.id
                    LEFT JOIN products p ON o.product_id = p.id
                    LEFT JOIN payment_methods pm ON o.payment_method_id = pm.id
                    LEFT JOIN payment_proofs pp ON o.id = pp.order_id
                    WHERE o.id = ?
                ");
                $stmt->execute([$_GET['id']]);
                $transaction = $stmt->fetch();
                
                if ($transaction) {
                    echo json_encode([
                        'success' => true,
                        'data' => $transaction
                    ]);
                } else {
                    echo json_encode([
                        'success' => false,
                        'message' => 'Transaksi tidak ditemukan'
                    ]);
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                echo json_encode([
                    'success' => false,
                    'message' => 'Gagal memuat detail transaksi'
                ]);
            }
            exit;
        }
    }

    // Handle POST requests (confirm/reject)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        
        try {
            $action = $_POST['action'] ?? '';
            $id = $_POST['id'] ?? 0;
            
            if (!$id) {
                throw new Exception('ID transaksi tidak valid');
            }
            
            // Confirm payment
            if ($action === 'confirm') {
                $stmt = $pdo->prepare("
                    UPDATE orders 
                    SET status = 'success', updated_at = NOW() 
                    WHERE id = ? AND status = 'checking'
                ");
                $stmt->execute([$id]);
                
                if ($stmt->rowCount() > 0) {
                    echo json_encode([
                        'success' => true,
                        'message' => 'Pembayaran dikonfirmasi'
                    ]);
                } else {
                    throw new Exception('Gagal mengkonfirmasi pembayaran atau status tidak sesuai');
                }
            }
            
            // Reject payment
            elseif ($action === 'reject') {
                $reason = $_POST['reason'] ?? 'Bukti pembayaran tidak valid';
                
                $stmt = $pdo->prepare("
                    UPDATE orders 
                    SET status = 'waiting_payment', updated_at = NOW() 
                    WHERE id = ? AND status = 'checking'
                ");
                $stmt->execute([$id]);
                
                if ($stmt->rowCount() > 0) {
                    echo json_encode([
                        'success' => true,
                        'message' => 'Pembayaran ditolak'
                    ]);
                } else {
                    throw new Exception('Gagal menolak pembayaran atau status tidak sesuai');
                }
            }
            
            else {
                throw new Exception('Action tidak valid');
            }
            
        } catch (Exception $e) {
            error_log($e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
        exit;
    }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MLR Game Store - Admin Panel</title>
    <link rel="icon" type="image/x-icon" href="<?php echo function_exists('build_asset_url') ? build_asset_url('/assets/img/favicon.ico') : (defined('BASE_URL') ? rtrim(BASE_URL, '/') . '/assets/img/favicon.ico' : '/assets/img/favicon.ico'); ?>">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        * { 
            font-family: 'Plus Jakarta Sans', sans-serif;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: linear-gradient(180deg, #0f172a 0%, #1e1b4b 100%);
        }
        
        .sidebar {
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            border-right: 1px solid rgba(255, 255, 255, 0.05);
        }

        .nav-item {
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .nav-item:hover {
            background: rgba(244, 63, 94, 0.1);
            border-left: 3px solid #f43f5e;
        }

        .nav-item.active {
            background: linear-gradient(90deg, rgba(244, 63, 94, 0.15) 0%, transparent 100%);
            border-left: 3px solid #f43f5e;
        }
        
        .stat-card {
            background: #1e293b;
            border: 1px solid rgba(255, 255, 255, 0.05);
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
        }

        .main-content {
            background: #0f172a;
        }

        .table-card {
            background: #1e293b;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.7);
            backdrop-filter: blur(5px);
        }

        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: #1e293b;
            border-radius: 20px;
            max-width: 800px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .proof-image {
            max-width: 100%;
            max-height: 400px;
            object-fit: contain;
            border-radius: 12px;
        }

        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        @media (max-width: 1024px) {
            .table-card {
                overflow: hidden;
            }
            
            .table-responsive table {
                min-width: 800px;
            }
        }

        /* Mobile Card View - Alternatif untuk Mobile */
        @media (max-width: 768px) {
            .desktop-table {
                display: none;
            }
            
            .mobile-cards {
                display: block;
            }
            
            .transaction-card {
                background: #1e293b;
                border: 1px solid rgba(255, 255, 255, 0.05);
                border-radius: 12px;
                padding: 16px;
                margin-bottom: 12px;
            }
            
            .transaction-card:hover {
                background: #334155;
            }
        }

        @media (min-width: 769px) {
            .mobile-cards {
                display: none;
            }
            
            .desktop-table {
                display: block;
            }
        }
    </style>
</head>
<body class="min-h-screen">

    <!-- Sidebar -->
    <?php include __DIR__ . '/admin_navbar.php'; ?>
    <!-- Main Content -->
    <main class="main-content lg:ml-64 min-h-screen">
        <header class="bg-slate-800 bg-opacity-30 backdrop-blur-sm border-b border-slate-700 border-opacity-50 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-white text-2xl font-bold mb-1">Dashboard Overview</h2>
                    <p class="text-gray-400 text-sm">Selamat datang kembali, <?= htmlspecialchars($admin['name']) ?>!</p>
                </div>
                <button onclick="refreshDashboard()" class="bg-gradient-to-r from-rose-500 to-pink-600 hover:from-rose-600 hover:to-pink-700 text-white px-6 py-3 rounded-xl font-semibold transition-all shadow-lg">
                    <i class="fas fa-sync-alt mr-2"></i> Refresh
                </button>
            </div>
        </header>

        <div class="p-6">
            <!-- Stats Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="stat-card rounded-2xl p-6">
                    <div class="flex items-start justify-between mb-4">
                        <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-cyan-500 rounded-xl flex items-center justify-center">
                            <i class="fas fa-receipt text-white text-xl"></i>
                        </div>
                        <span class="bg-green-500 bg-opacity-10 text-green-400 px-2 py-1 rounded-lg text-xs font-semibold">Total</span>
                    </div>
                    <p class="text-gray-400 text-sm mb-1">Total Transaksi</p>
                    <h3 id="statTotal" class="text-white text-3xl font-bold mb-1">
                        <span class="loading"></span>
                    </h3>
                    <p class="text-gray-500 text-xs">All time transactions</p>
                </div>

                <div class="stat-card rounded-2xl p-6">
                    <div class="flex items-start justify-between mb-4">
                        <div class="w-12 h-12 bg-gradient-to-br from-amber-500 to-orange-500 rounded-xl flex items-center justify-center">
                            <i class="fas fa-clock text-white text-xl"></i>
                        </div>
                        <span class="bg-amber-500 bg-opacity-10 text-amber-400 px-2 py-1 rounded-lg text-xs font-semibold">Pending</span>
                    </div>
                    <p class="text-gray-400 text-sm mb-1">Menunggu Pembayaran</p>
                    <h3 id="statPending" class="text-white text-3xl font-bold mb-1">
                        <span class="loading"></span>
                    </h3>
                    <p class="text-gray-500 text-xs">Belum upload bukti</p>
                </div>

                <div class="stat-card rounded-2xl p-6">
                    <div class="flex items-start justify-between mb-4">
                        <div class="w-12 h-12 bg-gradient-to-br from-violet-500 to-purple-500 rounded-xl flex items-center justify-center">
                            <i class="fas fa-money-bill-wave text-white text-xl"></i>
                        </div>
                        <span class="bg-violet-500 bg-opacity-10 text-violet-400 px-2 py-1 rounded-lg text-xs font-semibold">Review</span>
                    </div>
                    <p class="text-gray-400 text-sm mb-1">Perlu Dicek</p>
                    <h3 id="statReview" class="text-white text-3xl font-bold mb-1">
                        <span class="loading"></span>
                    </h3>
                    <p class="text-gray-500 text-xs">Bukti sudah diupload</p>
                </div>

                <div class="stat-card rounded-2xl p-6">
                    <div class="flex items-start justify-between mb-4">
                        <div class="w-12 h-12 bg-gradient-to-br from-emerald-500 to-green-500 rounded-xl flex items-center justify-center">
                            <i class="fas fa-check-double text-white text-xl"></i>
                        </div>
                        <span class="bg-emerald-500 bg-opacity-10 text-emerald-400 px-2 py-1 rounded-lg text-xs font-semibold">Success</span>
                    </div>
                    <p class="text-gray-400 text-sm mb-1">Selesai</p>
                    <h3 id="statCompleted" class="text-white text-3xl font-bold mb-1">
                        <span class="loading"></span>
                    </h3>
                    <p class="text-gray-500 text-xs">Successfully completed</p>
                </div>
            </div>

            <!-- Recent Transactions -->
            <div class="table-card rounded-2xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-white text-xl font-bold">Transaksi Terbaru (Perlu Dicek)</h3>
                    <a href="transaksi.php" class="text-rose-400 hover:text-rose-300 text-sm font-semibold transition-colors">
                        Lihat Semua <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
                
                <!-- Desktop Table View -->
                <div class="desktop-table table-responsive">
                    <table class="w-full">
                        <thead>
                            <tr class="border-b border-slate-700">
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-4 px-4 whitespace-nowrap">ID</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-4 px-4 whitespace-nowrap">Customer</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-4 px-4 whitespace-nowrap">Product</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-4 px-4 whitespace-nowrap">Total</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-4 px-4 whitespace-nowrap">Status</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-4 px-4 whitespace-nowrap">Action</th>
                            </tr>
                        </thead>
                        <tbody id="dashboardTransactions">
                            <tr>
                                <td colspan="6" class="text-center py-8">
                                    <div class="loading mx-auto"></div>
                                    <p class="text-gray-400 mt-3">Loading data...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Mobile Card View -->
                <div class="mobile-cards" id="dashboardTransactionsMobile">
                    <div class="text-center py-8">
                        <div class="loading mx-auto"></div>
                        <p class="text-gray-400 mt-3">Loading data...</p>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal Detail Transaksi -->
    <div id="transactionModal" class="modal">
        <div class="modal-content">
            <div class="p-6 border-b border-slate-700">
                <div class="flex items-center justify-between">
                    <h3 class="text-white text-xl font-bold">Detail Transaksi</h3>
                    <button onclick="closeModal()" class="text-gray-400 hover:text-white">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            <div class="p-6" id="transactionDetail"></div>
        </div>
    </div>

    <script>
    // Fix Image Path
    function fixImagePath(path) {
        if (!path) return '';
        path = path.trim();
        
        if (path.startsWith('../uploads/')) {
            return '/MLR.gamestore/' + path.substring(3);
        }
        
        if (path.startsWith('./uploads/')) {
            return '/MLR.gamestore/' + path.substring(2);
        }
        
        const fixes = [
            { from: 'http://localhost/uploads/payment_proofs/', to: '/MLR.gamestore/uploads/payment_proofs/' },
            { from: 'http://localhost/uploads/', to: '/MLR.gamestore/uploads/' },
            { from: '/uploads/payment_proofs/', to: '/MLR.gamestore/uploads/payment_proofs/' },
            { from: '/uploads/', to: '/MLR.gamestore/uploads/' },
            { from: '/MLR.gamestore/MLR.gamestore/', to: '/MLR.gamestore/' }
        ];
        
        for (const fix of fixes) {
            if (path.includes(fix.from)) {
                return path.replace(fix.from, fix.to);
            }
        }
        
        if (!path.startsWith('/MLR.gamestore/') && !path.startsWith('http')) {
            if (path.startsWith('uploads/')) {
                path = '/MLR.gamestore/' + path;
            } else if (!path.startsWith('/')) {
                path = '/MLR.gamestore/uploads/payment_proofs/' + path;
            }
        }
        
        return path;
    }

    // Load Dashboard Stats
    async function loadStats() {
        try {
            const response = await fetch('?ajax=1&action=get_stats');
            const data = await response.json();
            
            if (data.success) {
                document.getElementById('statTotal').textContent = data.data.total;
                document.getElementById('statPending').textContent = data.data.pending;
                document.getElementById('statReview').textContent = data.data.review;
                document.getElementById('statCompleted').textContent = data.data.completed;
            }
        } catch (error) {
            console.error('Error loading stats:', error);
        }
    }

    // Load Recent Transactions
    async function loadRecentTransactions() {
        try {
            const response = await fetch('?ajax=1&action=get_recent');
            const data = await response.json();
            
            const tbody = document.getElementById('dashboardTransactions');
            const mobileContainer = document.getElementById('dashboardTransactionsMobile');
            
            if (data.success && data.data.length > 0) {
                tbody.innerHTML = data.data.map(t => {
                const currency = t.currency === 'MYR' ? 'RM' : 'Rp';
                const priceFormatted = parseInt(t.price || 0).toLocaleString(t.currency === 'MYR' ? 'en-MY' : 'id-ID');
                
                return `
                    <tr class="border-b border-slate-700 hover:bg-slate-800 hover:bg-opacity-30 transition-all">
                        <td class="py-4 px-4 text-rose-400 font-mono font-semibold whitespace-nowrap">${t.order_code}</td>
                        <td class="py-4 px-4 text-white">${t.customer_name || '-'}</td>
                        <td class="py-4 px-4 text-gray-300">${t.product_name || '-'}</td>
                        <td class="py-4 px-4 text-white font-semibold whitespace-nowrap">${currency} ${priceFormatted}</td>
                        <td class="py-4 px-4">
                            <span class="px-3 py-1 rounded-full text-xs font-semibold bg-violet-500 bg-opacity-10 text-violet-400 whitespace-nowrap">
                                <i class="fas fa-exclamation-circle mr-1"></i>Perlu Dicek
                            </span>
                        </td>
                        <td class="py-4 px-4">
                            <button onclick="viewTransaction(${t.id})" class="bg-gradient-to-r from-rose-500 to-pink-600 hover:from-rose-600 hover:to-pink-700 text-white px-4 py-2 rounded-lg text-sm font-semibold transition-all whitespace-nowrap">
                                <i class="fas fa-eye mr-1"></i> Cek Bukti
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
                
                // Mobile Cards
                mobileContainer.innerHTML = data.data.map(t => {
                const currency = t.currency === 'MYR' ? 'RM' : 'Rp';
                const priceFormatted = parseInt(t.price || 0).toLocaleString(t.currency === 'MYR' ? 'en-MY' : 'id-ID');
                
                return `
                    <div class="transaction-card">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <p class="text-rose-400 font-mono font-bold text-sm">${t.order_code}</p>
                                <p class="text-white font-semibold mt-1">${t.customer_name || '-'}</p>
                            </div>
                            <span class="px-2 py-1 rounded-full text-xs font-semibold bg-violet-500 bg-opacity-10 text-violet-400">
                                Perlu Dicek
                            </span>
                        </div>
                        
                        <div class="space-y-2 mb-3">
                            <div class="flex justify-between">
                                <span class="text-gray-400 text-sm">Product:</span>
                                <span class="text-gray-300 text-sm text-right">${t.product_name || '-'}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-400 text-sm">Total:</span>
                                <span class="text-white font-bold text-sm">${currency} ${priceFormatted}</span>
                            </div>
                        </div>
                        
                        <button onclick="viewTransaction(${t.id})" class="w-full bg-gradient-to-r from-rose-500 to-pink-600 hover:from-rose-600 hover:to-pink-700 text-white px-4 py-2 rounded-lg text-sm font-semibold transition-all">
                            <i class="fas fa-eye mr-2"></i> Cek Bukti Transfer
                        </button>
                    </div>
                `;
            }).join('');
            } else {
                const emptyState = `
                    <div class="py-8 text-center text-gray-400">
                        <i class="fas fa-check-circle text-4xl mb-3 block text-green-500"></i>
                        Tidak ada transaksi yang perlu dicek
                    </div>
                `;
                
                tbody.innerHTML = `<tr><td colspan="6">${emptyState}</td></tr>`;
                mobileContainer.innerHTML = emptyState;
            }
        } catch (error) {
            console.error('Error loading transactions:', error);
        }
    }

    // View Transaction Detail
    async function viewTransaction(id) {
        try {
            const response = await fetch(`?ajax=1&action=get_detail&id=${id}`);
            const data = await response.json();
            
            if (data.success) {
                const trx = data.data;
                const detail = document.getElementById('transactionDetail');
                
                const proofImage = fixImagePath(trx.payment_proof);
                const hasProof = proofImage && proofImage.trim() !== '';
                
                detail.innerHTML = `
                    <div class="space-y-6">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-gray-400 text-sm mb-1">ID Transaksi</p>
                                <p class="text-white font-semibold">${trx.order_code}</p>
                            </div>
                            <div>
                                <p class="text-gray-400 text-sm mb-1">Tanggal</p>
                                <p class="text-white font-semibold">${trx.created_at}</p>
                            </div>
                            <div>
                                <p class="text-gray-400 text-sm mb-1">Customer</p>
                                <p class="text-white font-semibold">${trx.customer_name}</p>
                                <p class="text-gray-400 text-xs">${trx.customer_email}</p>
                            </div>
                            <div>
                                <p class="text-gray-400 text-sm mb-1">No HP</p>
                                <p class="text-white font-semibold">${trx.customer_phone || '-'}</p>
                            </div>
                        </div>

                        <div class="border-t border-slate-700 pt-4">
                            <p class="text-gray-400 text-sm mb-1">Product</p>
                            <p class="text-white font-semibold">${trx.product_name}</p>
                        </div>

                        <div>
                            <p class="text-gray-400 text-sm mb-1">Game ID/Username</p>
                            <p class="text-white font-semibold">${trx.game_id}</p>
                        </div>

                        ${trx.server_id ? `
                            <div>
                                <p class="text-gray-400 text-sm mb-1">Server ID</p>
                                <p class="text-white font-semibold">${trx.server_id}</p>
                            </div>
                        ` : ''}

                        <div>
                            <p class="text-gray-400 text-sm mb-1">Metode Pembayaran</p>
                            <p class="text-white font-semibold">${trx.payment_method}</p>
                        </div>

                        <div>
                            <p class="text-gray-400 text-sm mb-1">Total Pembayaran</p>
                            <p class="text-white font-bold text-2xl">Rp ${parseInt(trx.price).toLocaleString('id-ID')}</p>
                        </div>

                        ${hasProof ? `
                            <div>
                                <p class="text-gray-400 text-sm mb-3">Bukti Transfer</p>
                                <img src="${proofImage}" class="proof-image border border-slate-700" 
                                     onerror="this.src='https://via.placeholder.com/400x600/1e293b/f43f5e?text=Gambar+Tidak+Tersedia'"
                                     alt="Bukti Transfer">
                                ${trx.payment_note ? `<p class="text-gray-400 text-sm mt-2">Catatan: ${trx.payment_note}</p>` : ''}
                            </div>

                            <div class="flex space-x-3">
                                <button onclick="confirmPayment(${trx.id})" class="flex-1 bg-gradient-to-r from-emerald-500 to-green-500 hover:from-emerald-600 hover:to-green-600 text-white px-6 py-3 rounded-lg font-semibold transition-all">
                                    <i class="fas fa-check mr-2"></i> Konfirmasi Pembayaran
                                </button>
                                <button onclick="rejectPayment(${trx.id})" class="flex-1 bg-gradient-to-r from-red-500 to-rose-500 hover:from-red-600 hover:to-rose-600 text-white px-6 py-3 rounded-lg font-semibold transition-all">
                                    <i class="fas fa-times mr-2"></i> Tolak
                                </button>
                            </div>
                        ` : `
                            <div class="bg-amber-500 bg-opacity-10 border border-amber-500 border-opacity-20 rounded-lg p-4">
                                <p class="text-amber-400 text-sm">
                                    <i class="fas fa-clock mr-2"></i>
                                    Customer belum upload bukti pembayaran
                                </p>
                            </div>
                        `}
                    </div>
                `;
                
                document.getElementById('transactionModal').classList.add('active');
            } else {
                alert('Gagal memuat detail: ' + data.message);
            }
        } catch (error) {
            console.error('Error:', error);
            alert('Terjadi kesalahan saat memuat detail');
        }
    }

    // Confirm Payment
    async function confirmPayment(id) {
        if (!confirm('Konfirmasi pembayaran sudah diterima?')) return;
        
        try {
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'confirm');
            formData.append('id', id);
            
            const response = await fetch('', {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            
            if (data.success) {
                alert('✅ Pembayaran dikonfirmasi! Status diupdate.');
                closeModal();
                refreshDashboard();
            } else {
                alert('Gagal: ' + data.message);
            }
        } catch (error) {
            console.error('Error confirming payment:', error);
            alert('Terjadi kesalahan');
        }
    }

    // Reject Payment
    async function rejectPayment(id) {
        const reason = prompt('Alasan penolakan:');
        if (!reason) return;
        
        try {
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'reject');
            formData.append('id', id);
            formData.append('reason', reason);
            
            const response = await fetch('', {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            
            if (data.success) {
                alert('❌ Pembayaran ditolak. Customer akan diberitahu.');
                closeModal();
                refreshDashboard();
            } else {
                alert('Gagal: ' + data.message);
            }
        } catch (error) {
            console.error('Error rejecting payment:', error);
            alert('Terjadi kesalahan');
        }
    }

    // Close Modal
    function closeModal() {
        document.getElementById('transactionModal').classList.remove('active');
    }

    // Refresh Dashboard
    function refreshDashboard() {
        loadStats();
        loadRecentTransactions();
    }

    // Initialize
    refreshDashboard();
    
    // Auto refresh every 30 seconds
    setInterval(refreshDashboard, 30000);
</script>