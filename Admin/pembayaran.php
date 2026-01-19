<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';

// Get current admin info
$admin = getCurrentAdmin();


// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    try {
        switch ($_POST['action']) {
            case 'add':
                $name = $_POST['name'];
                $type = $_POST['type'];
                $account_name = $_POST['owner'];
                $account_number = $_POST['number'];
                $image = null;
                
                // Handle image upload
                if (isset($_FILES['qris']) && $_FILES['qris']['error'] === 0) {
                    $upload_dir = '../uploads/payments/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
                    if (!in_array($_FILES['qris']['type'], $allowed_types)) {
                        throw new Exception('Format file tidak valid. Gunakan JPG, PNG, atau GIF.');
                    }
                    
                    $file_extension = pathinfo($_FILES['qris']['name'], PATHINFO_EXTENSION);
                    $file_name = uniqid() . '_' . time() . '.' . $file_extension;
                    $file_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($_FILES['qris']['tmp_name'], $file_path)) {
                        $image = $file_path;
                    }
                }
                
                $stmt = $pdo->prepare("INSERT INTO payment_methods (name, type, account_name, account_number, image, status) VALUES (?, ?, ?, ?, ?, 'active')");
                $stmt->execute([$name, $type, $account_name, $account_number, $image]);
                
                echo json_encode(['success' => true, 'message' => 'Metode pembayaran berhasil ditambahkan!']);
                exit;
                
            case 'update':
                $id = $_POST['id'];
                $name = $_POST['name'];
                $type = $_POST['type'];
                $account_name = $_POST['owner'];
                $account_number = $_POST['number'];
                
                // Get current image
                $stmt = $pdo->prepare("SELECT image FROM payment_methods WHERE id = ?");
                $stmt->execute([$id]);
                $current = $stmt->fetch();
                $image = $current['image'];
                
                // Handle image upload
                if (isset($_FILES['qris']) && $_FILES['qris']['error'] === 0) {
                    $upload_dir = '../uploads/payments/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
                    if (!in_array($_FILES['qris']['type'], $allowed_types)) {
                        throw new Exception('Format file tidak valid. Gunakan JPG, PNG, atau GIF.');
                    }
                    
                    $file_extension = pathinfo($_FILES['qris']['name'], PATHINFO_EXTENSION);
                    $file_name = uniqid() . '_' . time() . '.' . $file_extension;
                    $file_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($_FILES['qris']['tmp_name'], $file_path)) {
                        // Delete old image
                        if ($current['image'] && file_exists($current['image'])) {
                            unlink($current['image']);
                        }
                        $image = $file_path;
                    }
                }
                
                $stmt = $pdo->prepare("UPDATE payment_methods SET name = ?, type = ?, account_name = ?, account_number = ?, image = ? WHERE id = ?");
                $stmt->execute([$name, $type, $account_name, $account_number, $image, $id]);
                
                echo json_encode(['success' => true, 'message' => 'Metode pembayaran berhasil diupdate!']);
                exit;
                
            case 'delete':
                $id = $_POST['id'];
                
                // Get image path before delete
                $stmt = $pdo->prepare("SELECT image FROM payment_methods WHERE id = ?");
                $stmt->execute([$id]);
                $payment = $stmt->fetch();
                
                $stmt = $pdo->prepare("DELETE FROM payment_methods WHERE id = ?");
                $stmt->execute([$id]);
                
                // Delete image file
                if ($payment['image'] && file_exists($payment['image'])) {
                    unlink($payment['image']);
                }
                
                echo json_encode(['success' => true, 'message' => 'Metode pembayaran berhasil dihapus!']);
                exit;
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Fetch all payment methods
try {
    $stmt = $pdo->query("SELECT * FROM payment_methods WHERE status = 'active' ORDER BY id DESC");
    $paymentMethods = $stmt->fetchAll();
} catch (PDOException $e) {
    $paymentMethods = [];
    error_log($e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MLR Game Store - Metode Pembayaran</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" type="image/x-icon" href="<?php echo function_exists('build_asset_url') ? build_asset_url('/assets/img/favicon.ico') : (defined('BASE_URL') ? rtrim(BASE_URL, '/') . '/assets/img/favicon.ico' : '/assets/img/favicon.ico'); ?>">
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
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .image-preview {
            width: 100%;
            height: 200px;
            object-fit: contain;
            border-radius: 12px;
            background: white;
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
                    <h2 class="text-white text-2xl font-bold">Metode Pembayaran</h2>
                    <p class="text-gray-400 text-sm">Kelola QRIS, rekening bank, dan e-wallet</p>
                </div>
                <button onclick="openPaymentModal()" class="bg-gradient-to-r from-rose-500 to-pink-600 hover:from-rose-600 hover:to-pink-700 text-white px-6 py-3 rounded-xl font-semibold transition-all shadow-lg">
                    <i class="fas fa-plus mr-2"></i> Tambah Metode
                </button>
            </div>
        </header>

        <div class="p-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6" id="paymentsList"></div>
        </div>
    </main>

    <!-- Modal Add/Edit Payment -->
    <div id="paymentModal" class="modal">
        <div class="modal-content">
            <div class="p-6 border-b border-slate-700">
                <div class="flex items-center justify-between">
                    <h3 class="text-white text-xl font-bold" id="modalTitle">Tambah Metode Pembayaran</h3>
                    <button onclick="closeModal()" class="text-gray-400 hover:text-white">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            <div class="p-6">
                <form id="paymentForm" class="space-y-4" enctype="multipart/form-data">
                    <input type="hidden" id="paymentId" name="id">
                    <input type="hidden" id="formAction" name="action" value="add">
                    
                    <div>
                        <label class="text-gray-400 text-sm mb-2 block">Nama Metode</label>
                        <input type="text" id="paymentName" name="name" placeholder="Contoh: DANA, BCA, Mandiri" class="w-full bg-slate-700 text-white px-4 py-3 rounded-lg border border-slate-600 focus:border-rose-500 focus:outline-none" required>
                    </div>

                    <div>
                        <label class="text-gray-400 text-sm mb-2 block">Tipe</label>
                        <select id="paymentType" name="type" class="w-full bg-slate-700 text-white px-4 py-3 rounded-lg border border-slate-600 focus:border-rose-500 focus:outline-none" required>
                            <option value="">Pilih Tipe</option>
                            <option value="bank">Bank Transfer</option>
                            <option value="ewallet">E-Wallet</option>
                            <option value="qris">QRIS</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-gray-400 text-sm mb-2 block">Nomor Rekening/HP</label>
                        <input type="text" id="paymentNumber" name="number" placeholder="Contoh: 1234567890" class="w-full bg-slate-700 text-white px-4 py-3 rounded-lg border border-slate-600 focus:border-rose-500 focus:outline-none" required>
                    </div>

                    <div>
                        <label class="text-gray-400 text-sm mb-2 block">Atas Nama</label>
                        <input type="text" id="paymentOwner" name="owner" placeholder="Contoh: MLR Store" class="w-full bg-slate-700 text-white px-4 py-3 rounded-lg border border-slate-600 focus:border-rose-500 focus:outline-none" required>
                    </div>

                    <div>
                        <label class="text-gray-400 text-sm mb-2 block">Upload QRIS (Opsional)</label>
                        <input type="file" id="paymentQris" name="qris" accept="image/*" class="w-full bg-slate-700 text-white px-4 py-3 rounded-lg border border-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-rose-500 file:text-white file:cursor-pointer hover:file:bg-rose-600">
                        <p class="text-gray-500 text-xs mt-2">*Upload gambar QRIS jika tipe pembayaran adalah QRIS atau E-Wallet</p>
                    </div>

                    <div id="imagePreviewContainer" class="hidden">
                        <label class="text-gray-400 text-sm mb-2 block">Preview QRIS</label>
                        <img id="imagePreview" class="image-preview border border-slate-700">
                    </div>

                    <div class="flex space-x-3 pt-4">
                        <button type="submit" class="flex-1 bg-gradient-to-r from-rose-500 to-pink-600 hover:from-rose-600 hover:to-pink-700 text-white px-6 py-3 rounded-lg font-semibold transition-all">
                            <i class="fas fa-save mr-2"></i> Simpan
                        </button>
                        <button type="button" onclick="closeModal()" class="px-6 py-3 bg-slate-700 hover:bg-slate-600 text-white rounded-lg transition-all">
                            Batal
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Load payment methods from PHP
        let paymentMethods = <?php echo json_encode($paymentMethods); ?>;
        let editingId = null;

        // Load Payments
        function loadPayments() {
            const grid = document.getElementById('paymentsList');
            
            if (paymentMethods.length === 0) {
                grid.innerHTML = `
                    <div class="col-span-2 text-center py-12">
                        <i class="fas fa-credit-card text-gray-600 text-5xl mb-4"></i>
                        <p class="text-gray-400">Belum ada metode pembayaran</p>
                        <button onclick="openPaymentModal()" class="mt-4 bg-gradient-to-r from-rose-500 to-pink-600 text-white px-6 py-3 rounded-lg font-semibold">
                            <i class="fas fa-plus mr-2"></i> Tambah Metode
                        </button>
                    </div>
                `;
                return;
            }
            
            grid.innerHTML = paymentMethods.map(p => {
                const typeConfig = {
                    bank: { class: 'bg-blue-500 bg-opacity-10 text-blue-400', icon: 'fa-university', text: 'Bank Transfer' },
                    ewallet: { class: 'bg-emerald-500 bg-opacity-10 text-emerald-400', icon: 'fa-wallet', text: 'E-Wallet' },
                    qris: { class: 'bg-violet-500 bg-opacity-10 text-violet-400', icon: 'fa-qrcode', text: 'QRIS' }
                };
                const config = typeConfig[p.type] || typeConfig.bank;

                return `
                    <div class="stat-card rounded-2xl p-6">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center space-x-3">
                                <div class="w-12 h-12 bg-gradient-to-br from-rose-500 to-pink-600 rounded-xl flex items-center justify-center">
                                    <i class="fas ${config.icon} text-white text-xl"></i>
                                </div>
                                <div>
                                    <h4 class="text-white font-bold text-lg">${p.name}</h4>
                                    <span class="px-3 py-1 rounded-lg text-xs font-semibold ${config.class}">
                                        ${config.text}
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        ${p.image ? `
                            <div class="mb-4 bg-white rounded-lg p-3">
                                <img src="${p.image}" class="w-full h-48 object-contain rounded-lg">
                            </div>
                        ` : ''}
                        
                        <div class="space-y-3 mb-4">
                            <div class="bg-slate-800 bg-opacity-50 p-3 rounded-lg">
                                <p class="text-gray-400 text-xs mb-1">Nomor Rekening/HP</p>
                                <p class="text-white font-mono font-semibold text-lg">${p.account_number}</p>
                            </div>
                            <div class="bg-slate-800 bg-opacity-50 p-3 rounded-lg">
                                <p class="text-gray-400 text-xs mb-1">Atas Nama</p>
                                <p class="text-white font-semibold">${p.account_name}</p>
                            </div>
                        </div>
                        
                        <div class="flex space-x-2">
                            <button onclick="editPayment(${p.id})" class="flex-1 bg-slate-700 hover:bg-slate-600 text-gray-300 hover:text-white px-4 py-2 rounded-lg transition-all font-semibold">
                                <i class="fas fa-edit mr-1"></i> Edit
                            </button>
                            <button onclick="deletePayment(${p.id})" class="bg-red-500 bg-opacity-20 hover:bg-opacity-30 text-red-400 hover:text-red-300 px-4 py-2 rounded-lg transition-all">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                `;
            }).join('');
        }

        // Open Modal
        function openPaymentModal() {
            editingId = null;
            document.getElementById('modalTitle').textContent = 'Tambah Metode Pembayaran';
            document.getElementById('paymentForm').reset();
            document.getElementById('formAction').value = 'add';
            document.getElementById('imagePreviewContainer').classList.add('hidden');
            document.getElementById('paymentModal').classList.add('active');
        }

        // Edit Payment
        function editPayment(id) {
            const payment = paymentMethods.find(p => p.id === id);
            if (!payment) return;

            editingId = id;
            document.getElementById('modalTitle').textContent = 'Edit Metode Pembayaran';
            document.getElementById('paymentId').value = payment.id;
            document.getElementById('formAction').value = 'update';
            document.getElementById('paymentName').value = payment.name;
            document.getElementById('paymentType').value = payment.type;
            document.getElementById('paymentNumber').value = payment.account_number;
            document.getElementById('paymentOwner').value = payment.account_name;

            if (payment.image) {
                document.getElementById('imagePreview').src = payment.image;
                document.getElementById('imagePreviewContainer').classList.remove('hidden');
            }

            document.getElementById('paymentModal').classList.add('active');
        }

        // Delete Payment
        function deletePayment(id) {
            if (confirm('Apakah Anda yakin ingin menghapus metode pembayaran ini?')) {
                const formData = new FormData();
                formData.append('action', 'delete');
                formData.append('id', id);

                fetch('pembayaran.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showNotification(data.message, 'success');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showNotification(data.message, 'error');
                    }
                })
                .catch(error => {
                    showNotification('Terjadi kesalahan: ' + error, 'error');
                });
            }
        }

        // Close Modal
        function closeModal() {
            document.getElementById('paymentModal').classList.remove('active');
            editingId = null;
        }

        // Preview Image
        document.getElementById('paymentQris').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('imagePreview').src = e.target.result;
                    document.getElementById('imagePreviewContainer').classList.remove('hidden');
                };
                reader.readAsDataURL(file);
            }
        });

        // Submit Form
        document.getElementById('paymentForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const formData = new FormData(this);

            fetch('pembayaran.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification(data.message, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showNotification(data.message, 'error');
                }
            })
            .catch(error => {
                showNotification('Terjadi kesalahan: ' + error, 'error');
            });
        });

        // Show Notification
        function showNotification(message, type = 'success') {
            const bgColor = type === 'success' ? 'from-emerald-500 to-green-500' : 'from-red-500 to-rose-500';
            const notification = document.createElement('div');
            notification.className = `fixed top-6 right-6 bg-gradient-to-r ${bgColor} text-white px-6 py-4 rounded-xl shadow-lg z-[9999]`;
            notification.innerHTML = `
                <div class="flex items-center space-x-3">
                    <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} text-xl"></i>
                    <span class="font-semibold">${message}</span>
                </div>
            `;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.remove();
            }, 3000);
        }

        // Initialize
        loadPayments();
    </script>

</body>
</html>