<?php
// public/product-detail.php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_logged_in']) || $_SESSION['user_logged_in'] !== true) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
    header('Location: login.php');
    exit;
}

// ============================================
// HANDLE API REQUESTS
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    if ($_POST['action'] === 'create_order') {
        try {
            // Generate unique order code
            $order_code = 'ORD-' . strtoupper(uniqid());
            
            $product_id = $_POST['product_id'] ?? 0;
            $package_id = $_POST['package_id'] ?? 0;
            $game_id = $_POST['game_id'] ?? '';
            $server_id = $_POST['server_id'] ?? '';
            $payment_method_id = $_POST['payment_method_id'] ?? 0;
            $price = $_POST['price'] ?? 0;
            $currency = $_POST['currency'] ?? 'IDR';
            $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
            
            // Validation
            if (!$product_id || !$package_id || !$game_id || !$payment_method_id || !$price) {
                echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
                exit;
            }
            
            // Insert order
            $stmt = $pdo->prepare("
                INSERT INTO orders (order_code, user_id, product_id, game_id, server_id, payment_method_id, price, currency, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'waiting_payment')
            ");
            
            $stmt->execute([
                $order_code,
                $user_id,
                $product_id,
                $game_id,
                $server_id,
                $payment_method_id,
                $price,
                $currency
            ]);
            
            $order_id = $pdo->lastInsertId();
            
            echo json_encode([
                'success' => true,
                'message' => 'Order berhasil dibuat!',
                'order_id' => $order_id,
                'order_code' => $order_code
            ]);
            
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// ============================================
// GET PRODUCT DATA
// ============================================
$product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$product_id) {
    header('Location: products.php');
    exit;
}

// Get user's preferred currency from session or default to IDR
$preferredCurrency = $_SESSION['currency'] ?? 'IDR';

// Fetch product detail
$stmt = $pdo->prepare("
    SELECT p.*, c.name as category_name, c.slug as category_slug
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.id = ? AND p.status = 'active'
");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if (!$product) {
    header('Location: products.php');
    exit;
}

// Fetch packages for this product
$pkg_stmt = $pdo->prepare("
    SELECT * FROM packages 
    WHERE product_id = ? 
    ORDER BY price ASC
");
$pkg_stmt->execute([$product_id]);
$packages = $pkg_stmt->fetchAll();

// Fetch payment methods
$payment_stmt = $pdo->query("SELECT * FROM payment_methods WHERE status = 'active' ORDER BY name");
$payment_methods = $payment_stmt->fetchAll();

// Fix image path
$imageUrl = $product['image'];
if ($imageUrl && !str_starts_with($imageUrl, 'http')) {
    if (str_starts_with($imageUrl, '/assets/')) {
        $imageUrl = '/MLR.gamestore' . $imageUrl;
    } else if (str_starts_with($imageUrl, 'assets/')) {
        $imageUrl = '/MLR.gamestore/' . $imageUrl;
    }
}
if (!$imageUrl) {
    $imageUrl = '/MLR.gamestore/assets/img/default-game.jpg';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($product['name']) ?> - MLR.GameStore</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" type="image/x-icon" href="<?php echo function_exists('build_asset_url') ? build_asset_url('/assets/img/favicon.ico') : '/MLR.gamestore/assets/img/favicon.ico'; ?>">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            font-family: 'Poppins', sans-serif;
        }
        
        .gradient-bg {
            background: linear-gradient(135deg, #0a0e27 0%, #1a1f3a 50%, #2a1f3d 100%);
        }
        
        .card-gradient {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.05) 0%, rgba(255, 255, 255, 0.02) 100%);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        :root {
            --brand-pink: #ff2d6e;
            --brand-gradient-from: #7a0b2f;
            --brand-gradient-to: #ff2d6e;
        }

        .btn-brand {
            background: linear-gradient(90deg, var(--brand-gradient-from), var(--brand-gradient-to));
            color: white;
        }

        .btn-brand:hover {
            box-shadow: 0 12px 30px rgba(255,45,110,0.28);
            transform: translateY(-2px);
        }

        .btn-brand:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }

        .text-brand { color: var(--brand-pink); }
        
        .package-card {
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .package-card:hover {
            transform: translateY(-4px);
            border-color: var(--brand-pink) !important;
        }
        
        .package-card.selected {
            border-color: var(--brand-pink) !important;
            background: rgba(255, 45, 110, 0.1) !important;
        }
        
        .payment-card {
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .payment-card:hover {
            border-color: var(--brand-pink) !important;
        }
        
        .payment-card.selected {
            border-color: var(--brand-pink) !important;
            background: rgba(255, 45, 110, 0.1) !important;
        }

        .glass-effect {
            background: rgba(255, 255, 255, 0.03);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.08);
        }

        /* Currency Switcher */
        .currency-switcher {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            padding: 4px;
            display: inline-flex;
            gap: 4px;
        }

        .currency-btn {
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            background: transparent;
            color: rgba(255, 255, 255, 0.6);
        }

        .currency-btn.active {
            background: linear-gradient(135deg, var(--brand-gradient-from) 0%, var(--brand-gradient-to) 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(255, 45, 110, 0.35);
        }

        .currency-btn:hover:not(.active) {
            color: white;
            background: rgba(255, 255, 255, 0.05);
        }

        .price-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 6px;
            font-size: 10px;
            font-weight: 600;
            margin-right: 4px;
        }

        .price-badge-idr {
            background: rgba(16, 185, 129, 0.15);
            color: #10b981;
        }

        .price-badge-myr {
            background: rgba(59, 130, 246, 0.15);
            color: #3b82f6;
        }
    </style>
</head>
<body class="gradient-bg min-h-screen text-white">
    <?php require_once 'view/navbar.php'; ?>
    
    <div class="container mx-auto px-4 lg:px-8 pt-28 pb-16">
        <!-- Back Button -->
        <a href="products.php" class="inline-flex items-center text-gray-400 hover:text-white mb-6 transition">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
            </svg>
            Kembali ke Daftar Game
        </a>

        <div class="grid lg:grid-cols-3 gap-8">
            <!-- Product Info -->
            <div class="lg:col-span-1">
                <div class="card-gradient rounded-2xl overflow-hidden sticky top-24">
                    <img src="<?= htmlspecialchars($imageUrl) ?>" alt="<?= htmlspecialchars($product['name']) ?>" class="w-full h-64 object-cover" onerror="this.src='/MLR.gamestore/assets/img/default-game.jpg'">
                    <div class="p-6">
                        <div class="mb-3">
                            <span class="px-3 py-1 bg-pink-500/10 text-pink-400 rounded-full text-xs font-semibold">
                                <?= htmlspecialchars($product['category_name']) ?>
                            </span>
                        </div>
                        <h1 class="text-2xl font-bold text-white mb-3"><?= htmlspecialchars($product['name']) ?></h1>
                        <p class="text-gray-400 text-sm mb-4"><?= htmlspecialchars($product['description'] ?: 'Top up game terpercaya dan tercepat') ?></p>
                        
                        <!-- Currency Switcher -->
                        <div class="pt-4 border-t border-white/10">
                            <p class="text-xs text-gray-400 mb-2">Pilih Mata Uang:</p>
                            <div class="currency-switcher">
                                <button type="button" class="currency-btn <?php echo $preferredCurrency === 'IDR' ? 'active' : ''; ?>" onclick="switchCurrency('IDR')">
                                    🇮🇩 IDR
                                </button>
                                <button type="button" class="currency-btn <?php echo $preferredCurrency === 'MYR' ? 'active' : ''; ?>" onclick="switchCurrency('MYR')">
                                    🇲🇾 MYR
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Order Form -->
            <div class="lg:col-span-2">
                <form id="orderForm" class="space-y-6">
                    <input type="hidden" name="action" value="create_order">
                    <input type="hidden" name="product_id" value="<?= $product_id ?>">
                    <input type="hidden" id="selectedPackageId" name="package_id">
                    <input type="hidden" id="selectedPaymentId" name="payment_method_id">
                    <input type="hidden" id="selectedPrice" name="price">
                    <input type="hidden" id="selectedCurrency" name="currency" value="<?= $preferredCurrency ?>">
                    
                    <!-- Step 1: Pilih Paket -->
                    <div class="card-gradient rounded-2xl p-6">
                        <h3 class="text-xl font-bold text-white mb-4">
                            <span class="inline-flex items-center justify-center w-8 h-8 bg-pink-500/20 text-pink-400 rounded-full mr-2">1</span>
                            Pilih Paket
                        </h3>
                        
                        <?php if (empty($packages)): ?>
                            <div class="text-center py-8">
                                <p class="text-gray-400">Belum ada paket tersedia untuk game ini</p>
                            </div>
                        <?php else: ?>
                            <div id="packagesContainer" class="grid md:grid-cols-2 gap-4">
                                <!-- Packages will be loaded by JavaScript -->
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Step 2: Data Akun -->
                    <div class="card-gradient rounded-2xl p-6">
                        <h3 class="text-xl font-bold text-white mb-4">
                            <span class="inline-flex items-center justify-center w-8 h-8 bg-pink-500/20 text-pink-400 rounded-full mr-2">2</span>
                            Masukkan Data Akun
                        </h3>
                        <div class="space-y-4">
                            <div>
                                <label class="block text-gray-400 text-sm mb-2">User ID / Game ID <span class="text-red-400">*</span></label>
                                <input type="text" id="gameId" name="game_id" placeholder="Masukkan User ID" 
                                       class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white placeholder-gray-500 focus:outline-none focus:border-pink-500 transition" required>
                            </div>
                            <div>
                                <label class="block text-gray-400 text-sm mb-2">Server ID / Zone ID (Opsional)</label>
                                <input type="text" id="serverId" name="server_id" placeholder="Masukkan Server ID (jika ada)" 
                                       class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white placeholder-gray-500 focus:outline-none focus:border-pink-500 transition">
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Pilih Pembayaran -->
                    <div class="card-gradient rounded-2xl p-6">
                        <h3 class="text-xl font-bold text-white mb-4">
                            <span class="inline-flex items-center justify-center w-8 h-8 bg-pink-500/20 text-pink-400 rounded-full mr-2">3</span>
                            Pilih Metode Pembayaran
                        </h3>
                        
                        <?php if (empty($payment_methods)): ?>
                            <div class="text-center py-8">
                                <p class="text-gray-400">Belum ada metode pembayaran tersedia</p>
                            </div>
                        <?php else: ?>
                            <div class="space-y-3">
                                <?php foreach ($payment_methods as $payment): ?>
                                    <div class="payment-card bg-white/5 border border-white/10 rounded-xl p-4 flex items-center justify-between"
                                         data-payment-id="<?= $payment['id'] ?>"
                                         data-payment-name="<?= htmlspecialchars($payment['name']) ?>"
                                         onclick="selectPayment(this)">
                                        <div class="flex items-center space-x-3">
                                            <div class="w-12 h-12 bg-white/10 rounded-lg flex items-center justify-center">
                                                <?php if ($payment['image']): ?>
                                                    <img src="<?= htmlspecialchars($payment['image']) ?>" alt="<?= htmlspecialchars($payment['name']) ?>" class="w-8 h-8 object-contain">
                                                <?php else: ?>
                                                    <span class="text-2xl">💳</span>
                                                <?php endif; ?>
                                            </div>
                                            <div>
                                                <h4 class="text-white font-semibold"><?= htmlspecialchars($payment['name']) ?></h4>
                                                <p class="text-gray-400 text-sm"><?= htmlspecialchars($payment['type']) ?></p>
                                            </div>
                                        </div>
                                        <div class="w-5 h-5 border-2 border-white/30 rounded-full payment-radio"></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Order Summary -->
                    <div class="card-gradient rounded-2xl p-6">
                        <h3 class="text-xl font-bold text-white mb-4">Ringkasan Pesanan</h3>
                        <div class="space-y-3">
                            <div class="flex justify-between text-gray-400">
                                <span>Produk</span>
                                <span class="text-white"><?= htmlspecialchars($product['name']) ?></span>
                            </div>
                            <div class="flex justify-between text-gray-400">
                                <span>Paket</span>
                                <span class="text-white" id="summaryPackage">-</span>
                            </div>
                            <div class="flex justify-between text-gray-400">
                                <span>Metode Pembayaran</span>
                                <span class="text-white" id="summaryPayment">-</span>
                            </div>
                            <div class="border-t border-white/10 pt-3 mt-3">
                                <div class="flex justify-between">
                                    <span class="text-gray-400">Total Pembayaran</span>
                                    <span class="text-brand font-bold text-2xl" id="summaryTotal">-</span>
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" id="submitBtn" class="w-full btn-brand px-6 py-4 rounded-xl font-bold text-lg mt-6 transition-all">
                            Beli Sekarang
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <?php require_once 'view/footer.php'; ?>

    <script>
        // Data from PHP
        const packagesData = <?php echo json_encode($packages); ?>;
        let currentCurrency = '<?php echo $preferredCurrency; ?>';
        let selectedPackage = null;
        let selectedPayment = null;

        // Load packages on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadPackages();
        });

        // Switch currency
        function switchCurrency(currency) {
            currentCurrency = currency;
            
            // Update UI buttons
            document.querySelectorAll('.currency-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Update hidden input
            document.getElementById('selectedCurrency').value = currency;
            
            // Save to session (optional)
            fetch('products.php?action=set_currency', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({currency: currency})
            });
            
            // Reset selection and reload packages
            selectedPackage = null;
            document.getElementById('selectedPackageId').value = '';
            document.getElementById('selectedPrice').value = '';
            loadPackages();
            updateSummary();
        }

        // Format price based on currency
        function formatPrice(priceIDR, priceMYR) {
            if (currentCurrency === 'MYR') {
                const price = parseFloat(priceMYR || 0);
                if (price === 0) return '<span class="text-gray-500 text-sm">Harga belum diset</span>';
                return `<span class="price-badge price-badge-myr">MYR</span>RM ${price.toFixed(2)}`;
            } else {
                const price = parseInt(priceIDR || 0);
                if (price === 0) return '<span class="text-gray-500 text-sm">Harga belum diset</span>';
                return `<span class="price-badge price-badge-idr">IDR</span>Rp ${price.toLocaleString('id-ID')}`;
            }
        }

        // Get current price based on currency
        function getCurrentPrice(pkg) {
            if (currentCurrency === 'MYR') {
                return parseFloat(pkg.price_myr || 0);
            } else {
                return parseInt(pkg.price || 0);
            }
        }

        // Load packages
        function loadPackages() {
            const container = document.getElementById('packagesContainer');
            if (!container) return;

            container.innerHTML = packagesData.map(pkg => {
                const price = getCurrentPrice(pkg);
                const priceHTML = formatPrice(pkg.price, pkg.price_myr);
                
                return `
                    <div class="package-card bg-white/5 border border-white/10 rounded-xl p-4" 
                         data-package-id="${pkg.id}"
                         data-package-name="${pkg.name}"
                         data-package-amount="${pkg.amount}"
                         data-package-price-idr="${pkg.price}"
                         data-package-price-myr="${pkg.price_myr || 0}"
                         onclick="selectPackage(this)">
                        <div class="flex justify-between items-start mb-2">
                            <div>
                                <h4 class="text-white font-bold">${pkg.name}</h4>
                                <p class="text-gray-400 text-sm">${pkg.amount}</p>
                            </div>
                            <div class="w-5 h-5 border-2 border-white/30 rounded-full package-radio"></div>
                        </div>
                        <p class="text-brand font-bold text-lg">${priceHTML}</p>
                    </div>
                `;
            }).join('');
        }

        function selectPackage(element) {
            document.querySelectorAll('.package-card').forEach(card => {
                card.classList.remove('selected');
                card.querySelector('.package-radio').style.background = '';
            });
            
            element.classList.add('selected');
            element.querySelector('.package-radio').style.background = 'var(--brand-pink)';
            
            const priceIDR = parseInt(element.dataset.packagePriceIdr);
            const priceMYR = parseFloat(element.dataset.packagePriceMyr);
            const currentPrice = currentCurrency === 'MYR' ? priceMYR : priceIDR;
            
            selectedPackage = {
                id: element.dataset.packageId,
                name: element.dataset.packageName,
                amount: element.dataset.packageAmount,
                price: currentPrice,
                priceIDR: priceIDR,
                priceMYR: priceMYR
            };
            
            document.getElementById('selectedPackageId').value = selectedPackage.id;
            document.getElementById('selectedPrice').value = selectedPackage.price;
            
            updateSummary();
        }

        function selectPayment(element) {
            document.querySelectorAll('.payment-card').forEach(card => {
                card.classList.remove('selected');
                card.querySelector('.payment-radio').style.background = '';
            });
            
            element.classList.add('selected');
            element.querySelector('.payment-radio').style.background = 'var(--brand-pink)';
            
            selectedPayment = {
                id: element.dataset.paymentId,
                name: element.dataset.paymentName
            };
            
            document.getElementById('selectedPaymentId').value = selectedPayment.id;
            
            updateSummary();
        }

        function updateSummary() {
            if (selectedPackage) {
                document.getElementById('summaryPackage').textContent = 
                    `${selectedPackage.name} (${selectedPackage.amount})`;
                
                const priceHTML = formatPrice(selectedPackage.priceIDR, selectedPackage.priceMYR);
                document.getElementById('summaryTotal').innerHTML = priceHTML;
            } else {
                document.getElementById('summaryPackage').textContent = '-';
                document.getElementById('summaryTotal').textContent = '-';
            }
            
            if (selectedPayment) {
                document.getElementById('summaryPayment').textContent = selectedPayment.name;
            } else {
                document.getElementById('summaryPayment').textContent = '-';
            }
        }

        document.getElementById('orderForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            // Validation
            if (!selectedPackage) {
                alert('Pilih paket terlebih dahulu!');
                return;
            }
            
            const gameId = document.getElementById('gameId').value.trim();
            if (!gameId) {
                alert('Masukkan User ID/Game ID!');
                return;
            }
            
            if (!selectedPayment) {
                alert('Pilih metode pembayaran!');
                return;
            }
            
            // Disable submit button
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Memproses...';
            
            // Submit via AJAX
            const formData = new FormData(this);
            
            fetch('product-detail.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Redirect to payment page
                    window.location.href = 'payment.php?order_id=' + data.order_id;
                } else {
                    alert('Error: ' + data.message);
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Beli Sekarang';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Terjadi kesalahan. Silakan coba lagi.');
                submitBtn.disabled = false;
                submitBtn.textContent = 'Beli Sekarang';
            });
        });
    </script>
</body>
</html>