<?php
// admin/transaksi.php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';

// Get current admin info
$admin = getCurrentAdmin();

// Handle AJAX requests
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    $action = $_GET['action'] ?? '';
    
    // Get all transactions
    if ($action === 'get_all') {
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
                ORDER BY o.created_at DESC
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
    
    // Get single transaction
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
                SET status = 'pending', updated_at = NOW() 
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
    <title>MLR Game Store - Transaksi</title>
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

        .main-content {
            background: #0f172a;
        }

        .table-card {
            background: #1e293b;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }

        .transaction-card {
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 12px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }

        .transaction-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 30px rgba(244, 63, 94, 0.15);
            border-color: rgba(244, 63, 94, 0.3);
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

        .modal-content::-webkit-scrollbar {
            width: 8px;
        }

        .modal-content::-webkit-scrollbar-track {
            background: #0f172a;
        }

        .modal-content::-webkit-scrollbar-thumb {
            background: #f43f5e;
            border-radius: 4px;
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

        /* Hide table on mobile, show on desktop */
        @media (max-width: 768px) {
            .desktop-table {
                display: none;
            }
            .mobile-cards {
                display: block;
            }
        }

        @media (min-width: 769px) {
            .desktop-table {
                display: block;
            }
            .mobile-cards {
                display: none;
            }
        }
    </style>
</head>
<body class="min-h-screen">

    <!-- Sidebar -->
    <?php include __DIR__ . '/admin_navbar.php'; ?>

    <!-- Main Content -->
    <main class="main-content lg:ml-64 min-h-screen">
        <header class="bg-slate-800 bg-opacity-30 backdrop-blur-sm border-b border-slate-700 border-opacity-50 p-4 md:p-6">
            <h2 class="text-white text-xl md:text-2xl font-bold mb-1">Kelola Transaksi</h2>
            <p class="text-gray-400 text-sm">Cek dan approve pembayaran customer</p>
        </header>

        <div class="p-4 md:p-6">
            <div class="table-card rounded-xl md:rounded-2xl p-4 md:p-6">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-4 md:mb-6">
                    <h3 class="text-white text-lg md:text-xl font-bold">Semua Transaksi</h3>
                    <select id="filterStatus" onchange="filterTransactions()" class="bg-slate-700 text-white px-4 py-2 rounded-lg border border-slate-600 text-sm md:text-base w-full md:w-auto">
                        <option value="all">Semua Status</option>
                        <option value="pending">Menunggu Pembayaran</option>
                        <option value="waiting_payment">Menunggu Pembayaran</option>
                        <option value="checking">Pengecekan</option>
                        <option value="success">Sukses</option>
                    </select>
                </div>

                <!-- Desktop Table View -->
                <div class="desktop-table">
                    <table class="w-full table-fixed">
                        <colgroup>
                            <col style="width: 11%;">
                            <col style="width: 18%;">
                            <col style="width: 14%;">
                            <col style="width: 11%;">
                            <col style="width: 12%;">
                            <col style="width: 10%;">
                            <col style="width: 16%;">
                            <col style="width: 8%;">
                        </colgroup>
                        <thead>
                            <tr class="border-b border-slate-700">
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-3 px-2">Order ID</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-3 px-2">Customer</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-3 px-2">Product</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-3 px-2">Game ID</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-3 px-2">Total</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-3 px-2">Metode</th>
                                <th class="text-left text-gray-400 font-semibold text-xs uppercase py-3 px-2">Status</th>
                                <th class="text-center text-gray-400 font-semibold text-xs uppercase py-3 px-2">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="transactionsList">
                            <tr>
                                <td colspan="8" class="text-center py-8">
                                    <div class="loading mx-auto"></div>
                                    <p class="text-gray-400 mt-3">Loading data...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card View -->
                <div class="mobile-cards" id="transactionsCards">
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
            <div class="p-4 md:p-6 border-b border-slate-700">
                <div class="flex items-center justify-between">
                    <h3 class="text-white text-lg md:text-xl font-bold">Detail Transaksi</h3>
                    <button onclick="closeModal()" class="text-gray-400 hover:text-white">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            <div class="p-4 md:p-6" id="transactionDetail"></div>
        </div>
    </div>

    <script>
    let allTransactions = [];
    let filteredTransactions = [];

    // Load Transactions
    async function loadTransactions() {
        try {
            const response = await fetch('?ajax=1&action=get_all');
            const data = await response.json();
            
            if (data.success) {
                allTransactions = data.data;
                filteredTransactions = [...allTransactions];
                renderTransactions();
            } else {
                showError('Gagal memuat data transaksi');
            }
        } catch (error) {
            console.error('Error loading transactions:', error);
            showError('Terjadi kesalahan saat memuat data');
        }
    }

    // Render Transactions to Table & Cards
    function renderTransactions() {
        const tbody = document.getElementById('transactionsList');
        const cardsContainer = document.getElementById('transactionsCards');
        
        if (filteredTransactions.length === 0) {
            const emptyContent = `
                <div class="text-center py-8 text-gray-400">
                    <i class="fas fa-inbox text-4xl mb-3 opacity-50"></i>
                    <p>Tidak ada transaksi</p>
                </div>
            `;
            tbody.innerHTML = `<tr><td colspan="8">${emptyContent}</td></tr>`;
            cardsContainer.innerHTML = emptyContent;
            return;
        }

        const statusConfig = {
            pending: { class: 'bg-amber-500 bg-opacity-10 text-amber-400', text: 'Menunggu', icon: 'fa-clock' },
            waiting_payment: { class: 'bg-amber-500 bg-opacity-10 text-amber-400', text: 'Menunggu Pembayaran', icon: 'fa-clock' },
            checking: { class: 'bg-violet-500 bg-opacity-10 text-violet-400', text: 'Pengecekan', icon: 'fa-exclamation-circle' },
            success: { class: 'bg-emerald-500 bg-opacity-10 text-emerald-400', text: 'Sukses', icon: 'fa-check-double' }
        };

        // Desktop Table
        tbody.innerHTML = filteredTransactions.map(t => {
            const status = statusConfig[t.status] || statusConfig.pending;
            const currency = t.currency === 'MYR' ? 'RM' : 'Rp';
            const priceFormatted = t.currency === 'MYR' 
                ? (parseInt(t.price || 0) / 1000).toFixed(0) + 'k'
                : (parseInt(t.price || 0) / 1000).toFixed(0) + 'k';
            
            return `
                <tr class="border-b border-slate-700 hover:bg-slate-800 hover:bg-opacity-30 transition-all">
                    <td class="py-3 px-2">
                        <span class="text-rose-400 font-mono font-bold text-xs block truncate">${t.order_code}</span>
                    </td>
                    <td class="py-3 px-2">
                        <p class="text-white font-semibold text-xs mb-0.5 truncate">${t.customer_name || '-'}</p>
                        <p class="text-gray-400 text-[10px] truncate">${t.customer_email || '-'}</p>
                    </td>
                    <td class="py-3 px-2">
                        <span class="text-white text-xs block truncate">${t.product_name || '-'}</span>
                    </td>
                    <td class="py-3 px-2">
                        <span class="text-gray-300 text-xs block truncate">${t.game_id || '-'}</span>
                    </td>
                    <td class="py-3 px-2">
                        <span class="text-white font-bold text-xs block">${currency} ${priceFormatted}</span>
                    </td>
                    <td class="py-3 px-2">
                        <span class="text-gray-300 text-[10px] block truncate">${t.payment_method || '-'}</span>
                    </td>
                    <td class="py-3 px-2">
                        <span class="inline-flex items-center px-2 py-1 rounded-full text-[10px] font-bold ${status.class}">
                            <i class="fas ${status.icon} mr-1"></i><span class="truncate">${status.text}</span>
                        </span>
                    </td>
                    <td class="py-3 px-2 text-center">
                        <button onclick="viewTransaction(${t.id})" class="text-blue-400 hover:text-blue-300 transition-colors">
                            <i class="fas fa-eye text-base"></i>
                        </button>
                    </td>
                </tr>
            `;
        }).join('');

        // Mobile Cards
        cardsContainer.innerHTML = filteredTransactions.map(t => {
            const status = statusConfig[t.status] || statusConfig.pending;
            const currency = t.currency === 'MYR' ? 'RM' : 'Rp';
            const priceFormatted = parseInt(t.price || 0).toLocaleString(t.currency === 'MYR' ? 'en-MY' : 'id-ID');
            
            return `
                <div class="transaction-card">
                    <!-- Header -->
                    <div class="flex items-center justify-between mb-3 pb-3 border-b border-slate-700 border-opacity-50">
                        <div class="flex-1 min-w-0">
                            <p class="text-rose-400 font-mono font-bold text-sm mb-1">${t.order_code}</p>
                            <p class="text-white font-semibold text-base truncate">${t.customer_name || '-'}</p>
                            <p class="text-gray-400 text-xs truncate">${t.customer_email || '-'}</p>
                        </div>
                        <span class="flex-shrink-0 ml-2 px-3 py-1.5 rounded-lg text-xs font-bold ${status.class}">
                            <i class="fas ${status.icon} mr-1"></i>${status.text}
                        </span>
                    </div>
                    
                    <!-- Info Grid -->
                    <div class="grid grid-cols-2 gap-3 mb-3">
                        <div class="bg-slate-800 bg-opacity-50 rounded-lg p-2.5">
                            <div class="flex items-center space-x-1.5 mb-1">
                                <i class="fas fa-gamepad text-purple-400 text-xs"></i>
                                <p class="text-gray-400 text-xs font-medium">Product</p>
                            </div>
                            <p class="text-white text-sm font-semibold truncate">${t.product_name || '-'}</p>
                        </div>
                        <div class="bg-slate-800 bg-opacity-50 rounded-lg p-2.5">
                            <div class="flex items-center space-x-1.5 mb-1">
                                <i class="fas fa-id-card text-blue-400 text-xs"></i>
                                <p class="text-gray-400 text-xs font-medium">Game ID</p>
                            </div>
                            <p class="text-white text-sm font-semibold truncate">${t.game_id || '-'}</p>
                        </div>
                        <div class="bg-slate-800 bg-opacity-50 rounded-lg p-2.5">
                            <div class="flex items-center space-x-1.5 mb-1">
                                <i class="fas fa-wallet text-emerald-400 text-xs"></i>
                                <p class="text-gray-400 text-xs font-medium">Total</p>
                            </div>
                            <p class="text-white text-sm font-bold">${currency} ${priceFormatted}</p>
                        </div>
                        <div class="bg-slate-800 bg-opacity-50 rounded-lg p-2.5">
                            <div class="flex items-center space-x-1.5 mb-1">
                                <i class="fas fa-credit-card text-amber-400 text-xs"></i>
                                <p class="text-gray-400 text-xs font-medium">Metode</p>
                            </div>
                            <p class="text-white text-xs font-semibold truncate">${t.payment_method || '-'}</p>
                        </div>
                    </div>
                    
                    <!-- Button -->
                    <button onclick="viewTransaction(${t.id})" class="w-full bg-gradient-to-r from-blue-500 to-cyan-500 hover:from-blue-600 hover:to-cyan-600 text-white px-4 py-2.5 rounded-lg text-sm font-bold transition-all shadow-lg hover:shadow-xl">
                        <i class="fas fa-eye mr-2"></i> Lihat Detail
                    </button>
                </div>
            `;
        }).join('');
    }

    // Filter Transactions
    function filterTransactions() {
        const status = document.getElementById('filterStatus').value;
        filteredTransactions = status === 'all' ? [...allTransactions] : allTransactions.filter(t => t.status === status);
        renderTransactions();
    }

    // Fix Image Path
    function fixImagePath(path) {
        if (!path) return '';
        path = path.trim();
        
        if (path.startsWith('../uploads/')) {
            path = '/MLR.gamestore/' + path.substring(3);
            return path;
        }
        
        if (path.startsWith('./uploads/')) {
            path = '/MLR.gamestore/' + path.substring(2);
            return path;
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
                path = path.replace(fix.from, fix.to);
                return path;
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
                const canApprove = trx.status === 'checking' && hasProof;
                
                detail.innerHTML = `
                    <div class="space-y-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="bg-slate-800 bg-opacity-50 rounded-xl p-4">
                                <div class="flex items-center space-x-2 mb-2">
                                    <i class="fas fa-receipt text-rose-400"></i>
                                    <p class="text-gray-400 text-sm font-medium">ID Transaksi</p>
                                </div>
                                <p class="text-white font-bold">${trx.order_code}</p>
                            </div>
                            <div class="bg-slate-800 bg-opacity-50 rounded-xl p-4">
                                <div class="flex items-center space-x-2 mb-2">
                                    <i class="fas fa-calendar text-blue-400"></i>
                                    <p class="text-gray-400 text-sm font-medium">Tanggal</p>
                                </div>
                                <p class="text-white font-semibold">${trx.created_at}</p>
                            </div>
                        </div>

                        <div class="bg-slate-800 bg-opacity-50 rounded-xl p-4">
                            <div class="flex items-center space-x-2 mb-2">
                                <i class="fas fa-user text-emerald-400"></i>
                                <p class="text-gray-400 text-sm font-medium">Customer</p>
                            </div>
                            <p class="text-white font-semibold">${trx.customer_name || '-'}</p>
                            <p class="text-gray-400 text-sm">${trx.customer_email || '-'}</p>
                            <p class="text-gray-400 text-sm">${trx.customer_phone || '-'}</p>
                        </div>

                        <div class="bg-slate-800 bg-opacity-50 rounded-xl p-4">
                            <div class="flex items-center space-x-2 mb-2">
                                <i class="fas fa-gamepad text-purple-400"></i>
                                <p class="text-gray-400 text-sm font-medium">Product</p>
                            </div>
                            <p class="text-white font-semibold">${trx.product_name || '-'}</p>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="bg-slate-800 bg-opacity-50 rounded-xl p-4">
                                <div class="flex items-center space-x-2 mb-2">
                                    <i class="fas fa-id-card text-blue-400"></i>
                                    <p class="text-gray-400 text-sm font-medium">Game ID</p>
                                </div>
                                <p class="text-white font-semibold">${trx.game_id || '-'}</p>
                            </div>
                            ${trx.server_id ? `
                            <div class="bg-slate-800 bg-opacity-50 rounded-xl p-4">
                                <div class="flex items-center space-x-2 mb-2">
                                    <i class="fas fa-server text-cyan-400"></i>
                                    <p class="text-gray-400 text-sm font-medium">Server ID</p>
                                </div>
                                <p class="text-white font-semibold">${trx.server_id}</p>
                            </div>
                            ` : ''}
                        </div>

                        <div class="bg-slate-800 bg-opacity-50 rounded-xl p-4">
                            <div class="flex items-center space-x-2 mb-2">
                                <i class="fas fa-credit-card text-amber-400"></i>
                                <p class="text-gray-400 text-sm font-medium">Metode Pembayaran</p>
                            </div>
                            <p class="text-white font-semibold">${trx.payment_method || '-'}</p>
                        </div>

                        <div class="bg-gradient-to-r from-emerald-500/10 to-green-500/10 border border-emerald-500/20 rounded-xl p-4">
                            <div class="flex items-center space-x-2 mb-2">
                                <i class="fas fa-wallet text-emerald-400"></i>
                                <p class="text-gray-400 text-sm font-medium">Total Pembayaran</p>
                            </div>
                            <p class="text-white font-bold text-2xl">${trx.currency === 'MYR' ? 'RM' : 'Rp'} ${parseInt(trx.price || 0).toLocaleString(trx.currency === 'MYR' ? 'en-MY' : 'id-ID')}</p>
                        </div>

                        ${hasProof ? `
                            <div>
                                <p class="text-gray-400 text-sm mb-3 flex items-center space-x-2">
                                    <i class="fas fa-image text-blue-400"></i>
                                    <span>Bukti Transfer</span>
                                </p>
                                <img src="${proofImage}" class="proof-image border border-slate-700 bg-slate-800" 
                                     onerror="this.src='https://via.placeholder.com/400x600/1e293b/f43f5e?text=Gambar+Tidak+Tersedia'"
                                     alt="Bukti Transfer">
                                ${trx.payment_note ? `<p class="text-gray-400 text-sm mt-2 italic">Catatan: ${trx.payment_note}</p>` : ''}
                            </div>

                            ${canApprove ? `
                                <div class="flex flex-col sm:flex-row gap-3">
                                    <button onclick="confirmPayment(${trx.id})" 
                                        class="flex-1 bg-gradient-to-r from-emerald-500 to-green-500 hover:from-emerald-600 hover:to-green-600 text-white px-6 py-3 rounded-lg font-semibold transition-all shadow-lg hover:shadow-xl">
                                        <i class="fas fa-check mr-2"></i> Konfirmasi Pembayaran
                                    </button>
                                    <button onclick="rejectPayment(${trx.id})" 
                                        class="flex-1 bg-gradient-to-r from-red-500 to-rose-500 hover:from-red-600 hover:to-rose-600 text-white px-6 py-3 rounded-lg font-semibold transition-all shadow-lg hover:shadow-xl">
                                        <i class="fas fa-times mr-2"></i> Tolak
                                    </button>
                                </div>
                            ` : `
                                <div class="bg-blue-500 bg-opacity-10 border border-blue-500 border-opacity-20 rounded-lg p-4">
                                    <p class="text-blue-400 text-sm">
                                        <i class="fas fa-info-circle mr-2"></i>
                                        Transaksi ini sudah diproses atau tidak bisa diubah
                                    </p>
                                </div>
                            `}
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
                loadTransactions();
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
                loadTransactions();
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

    // Close modal when clicking outside
    document.getElementById('transactionModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeModal();
        }
    });

    // Show Error
    function showError(message) {
        const tbody = document.getElementById('transactionsList');
        const cardsContainer = document.getElementById('transactionsCards');
        const errorContent = `
            <div class="text-center py-8 text-red-400">
                <i class="fas fa-exclamation-triangle text-4xl mb-3"></i>
                <p>${message}</p>
            </div>
        `;
        tbody.innerHTML = `<tr><td colspan="8">${errorContent}</td></tr>`;
        cardsContainer.innerHTML = errorContent;
    }

    // Initialize
    loadTransactions();
    
    // Auto refresh every 30 seconds
    setInterval(loadTransactions, 30000);
</script>