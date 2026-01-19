<?php
// public/products.php
// Pastikan config dan session dimuat sebelum ada output
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

// ============================================
// HANDLE AJAX REQUEST FOR CURRENCY SWITCH
// ============================================
if (isset($_GET['action']) && $_GET['action'] === 'set_currency') {
    header('Content-Type: application/json');
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (isset($data['currency']) && in_array($data['currency'], ['IDR', 'MYR'])) {
        $_SESSION['currency'] = $data['currency'];
        echo json_encode(['success' => true, 'currency' => $data['currency']]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid currency']);
    }
    exit;
}

// ============================================
// CATEGORY MODEL
// ============================================
class Category {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    public function getAllActive() {
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, name, slug, created_at 
                FROM categories 
                ORDER BY name ASC
            ");
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Category::getAllActive Error: " . $e->getMessage());
            return [];
        }
    }
    
    public function getById($id) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, name, slug, created_at 
                FROM categories 
                WHERE id = ?
            ");
            $stmt->execute([$id]);
            return $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Category::getById Error: " . $e->getMessage());
            return null;
        }
    }
    
    public function getBySlug($slug) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, name, slug, created_at 
                FROM categories 
                WHERE slug = ?
            ");
            $stmt->execute([$slug]);
            return $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Category::getBySlug Error: " . $e->getMessage());
            return null;
        }
    }
}

// ============================================
// PRODUCT MODEL
// ============================================
class Product {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    public function getAllActive() {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    p.id,
                    p.category_id,
                    p.name,
                    p.description,
                    p.image,
                    p.status,
                    p.created_at,
                    c.name as category_name,
                    c.slug as category_slug,
                    (SELECT MIN(price) FROM packages WHERE product_id = p.id) as min_price_idr,
                    (SELECT MIN(price_myr) FROM packages WHERE product_id = p.id) as min_price_myr
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.status = 'active'
                ORDER BY p.created_at DESC
            ");
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Product::getAllActive Error: " . $e->getMessage());
            return [];
        }
    }
    
    public function getByCategory($categoryId, $limit = null) {
        try {
            $sql = "
                SELECT 
                    p.id,
                    p.category_id,
                    p.name,
                    p.description,
                    p.image,
                    p.status,
                    p.created_at,
                    c.name as category_name,
                    c.slug as category_slug,
                    (SELECT MIN(price) FROM packages WHERE product_id = p.id) as min_price_idr,
                    (SELECT MIN(price_myr) FROM packages WHERE product_id = p.id) as min_price_myr
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.category_id = ? AND p.status = 'active'
                ORDER BY p.name ASC
            ";
            
            if ($limit !== null) {
                $sql .= " LIMIT " . (int)$limit;
            }
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$categoryId]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Product::getByCategory Error: " . $e->getMessage());
            return [];
        }
    }
    
    public function getById($id) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    p.id,
                    p.category_id,
                    p.name,
                    p.description,
                    p.image,
                    p.status,
                    p.created_at,
                    c.name as category_name,
                    c.slug as category_slug
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.id = ?
            ");
            $stmt->execute([$id]);
            return $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Product::getById Error: " . $e->getMessage());
            return null;
        }
    }
    
    public function search($keyword) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    p.id,
                    p.category_id,
                    p.name,
                    p.description,
                    p.image,
                    p.status,
                    p.created_at,
                    c.name as category_name,
                    c.slug as category_slug,
                    (SELECT MIN(price) FROM packages WHERE product_id = p.id) as min_price_idr,
                    (SELECT MIN(price_myr) FROM packages WHERE product_id = p.id) as min_price_myr
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.name LIKE ? AND p.status = 'active'
                ORDER BY p.name ASC
            ");
            $stmt->execute(['%' . $keyword . '%']);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Product::search Error: " . $e->getMessage());
            return [];
        }
    }
    
    public function getGroupedByCategory() {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    p.id,
                    p.category_id,
                    p.name,
                    p.description,
                    p.image,
                    p.status,
                    p.created_at,
                    c.name as category_name,
                    c.slug as category_slug,
                    (SELECT MIN(price) FROM packages WHERE product_id = p.id) as min_price_idr,
                    (SELECT MIN(price_myr) FROM packages WHERE product_id = p.id) as min_price_myr
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.status = 'active'
                ORDER BY c.name ASC, p.name ASC
            ");
            $stmt->execute();
            $products = $stmt->fetchAll();
            
            // Group by category
            $grouped = [];
            foreach ($products as $product) {
                $categorySlug = $product['category_slug'];
                if (!isset($grouped[$categorySlug])) {
                    $grouped[$categorySlug] = [
                        'category_id' => $product['category_id'],
                        'category_name' => $product['category_name'],
                        'category_slug' => $categorySlug,
                        'products' => []
                    ];
                }
                $grouped[$categorySlug]['products'][] = $product;
            }
            
            return $grouped;
        } catch (PDOException $e) {
            error_log("Product::getGroupedByCategory Error: " . $e->getMessage());
            return [];
        }
    }
}

// Initialize models
$productModel = new Product($pdo);
$categoryModel = new Category($pdo);

// Get all products grouped by category for initial load
$productsGrouped = $productModel->getGroupedByCategory();

// Get user's preferred currency from session or default to IDR
$preferredCurrency = $_SESSION['currency'] ?? 'IDR';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Produk Top Up - MLR.GameStore</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" type="image/x-icon" href="<?php echo function_exists('build_asset_url') ? build_asset_url('/assets/img/favicon.ico') : (defined('BASE_URL') ? rtrim(BASE_URL, '/') . '/assets/img/favicon.ico' : '/assets/img/favicon.ico'); ?>">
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
        
        .card-hover {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .card-hover:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(255, 45, 110, 0.3);
            border-color: rgba(255, 45, 110, 0.5);
        }
        
        .glow-effect {
            box-shadow: 0 0 20px rgba(255, 45, 110, 0.38);
        }
        
        .shimmer {
            position: relative;
            overflow: hidden;
        }
        
        .shimmer::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            animation: shimmer 2s infinite;
        }
        
        @keyframes shimmer {
            100% {
                left: 100%;
            }
        }
        
        :root {
            --brand-dark: #6e0b2e;
            --brand-pink: #ff2d6e;
            --brand-gradient-from: #7a0b2f;
            --brand-gradient-to: #ff2d6e;
        }

        .category-active {
            background: linear-gradient(135deg, var(--brand-gradient-from) 0%, var(--brand-gradient-to) 100%);
            box-shadow: 0 4px 15px rgba(255, 45, 110, 0.35);
        }
        
        .search-glow:focus {
            box-shadow: 0 0 0 3px rgba(255, 45, 110, 0.18);
        }
        
        .badge-popular {
            background: linear-gradient(135deg, #ffd700 0%, #ffed4e 100%);
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.7;
            }
        }

        .btn-brand {
            background: linear-gradient(90deg, var(--brand-gradient-from), var(--brand-gradient-to));
            color: white;
        }

        .btn-brand:hover {
            box-shadow: 0 12px 30px rgba(255,45,110,0.28);
            transform: translateY(-2px);
        }

        .text-brand { color: var(--brand-pink); }

        .nominal-btn:hover { border-color: var(--brand-pink) !important; }
        .border-pink-500 { border-color: var(--brand-pink) !important; }
        .bg-pink-500\/10 { background-color: rgba(255,45,110,0.08) !important; }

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
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 14px;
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

        /* Slider styles */
        .slider-container {
            position: relative;
            overflow: hidden;
            padding: 0 40px;
        }

        .slider-wrapper {
            display: flex;
            gap: 24px;
            overflow-x: auto;
            scroll-behavior: smooth;
            scrollbar-width: none;
            -ms-overflow-style: none;
            padding: 10px 0;
        }

        .slider-wrapper::-webkit-scrollbar {
            display: none;
        }

        .slider-item {
            flex: 0 0 280px;
            min-width: 280px;
        }

        .slider-btn {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            z-index: 10;
            background: linear-gradient(135deg, var(--brand-gradient-from) 0%, var(--brand-gradient-to) 100%);
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(255, 45, 110, 0.4);
        }

        .slider-btn:hover {
            box-shadow: 0 6px 20px rgba(255, 45, 110, 0.6);
            transform: translateY(-50%) scale(1.1);
        }

        .slider-btn-prev {
            left: 0;
        }

        .slider-btn-next {
            right: 0;
        }

        .slider-btn:disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }

        @media (max-width: 768px) {
            .slider-container {
                padding: 0 10px;
            }
            
            .slider-item {
                flex: 0 0 240px;
                min-width: 240px;
            }

            .slider-btn {
                width: 32px;
                height: 32px;
            }
        }
    </style>
</head>
<body class="gradient-bg min-h-screen text-white overflow-x-hidden">
    <?php require_once 'view/navbar.php'; ?>
    
    <!-- Main Content -->
    <div class="container mx-auto px-4 lg:px-8 pt-28 pb-16">
        <!-- Header Section -->
        <div class="text-center mb-12">
            <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold text-white mb-4">
                Top Up <span class="text-transparent bg-clip-text bg-gradient-to-r from-pink-400 to-purple-400">Premium</span>
            </h1>
            <p class="text-gray-400 text-lg md:text-xl max-w-2xl mx-auto mb-6">
                Ribuan game tersedia dengan proses otomatis dan harga terjangkau
            </p>
            
            <!-- Currency Switcher -->
            <div class="flex justify-center">
                <div class="currency-switcher">
                    <button class="currency-btn <?php echo $preferredCurrency === 'IDR' ? 'active' : ''; ?>" onclick="switchCurrency('IDR')">
                        🇮🇩 IDR
                    </button>
                    <button class="currency-btn <?php echo $preferredCurrency === 'MYR' ? 'active' : ''; ?>" onclick="switchCurrency('MYR')">
                        🇲🇾 MYR
                    </button>
                </div>
            </div>
        </div>

        <!-- Search Section -->
        <div class="mb-12">
            <div class="max-w-3xl mx-auto">
                <div class="relative">
                    <input 
                        type="text" 
                        id="searchInput"
                        placeholder="Cari game favorit kamu..." 
                        class="w-full bg-white/5 border border-white/10 rounded-2xl px-6 py-4 pl-14 text-white placeholder-gray-500 focus:outline-none search-glow transition"
                    >
                    <svg class="w-6 h-6 text-gray-400 absolute left-5 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <!-- Products by Category -->
        <div id="categoriesContainer" class="space-y-12">
            <!-- Categories will be loaded here -->
        </div>

        <!-- Empty State -->
        <div id="emptyState" class="hidden text-center py-20">
            <div class="text-6xl mb-4">🎮</div>
            <h3 class="text-2xl font-bold text-white mb-2">Game tidak ditemukan</h3>
            <p class="text-gray-400">Coba cari dengan kata kunci lain</p>
        </div>
    </div>

    <!-- Footer -->
    <?php require_once 'view/footer.php'; ?>
    
    <script>
        // Data dari database
        const productsData = <?php echo json_encode($productsGrouped); ?>;
        let allProducts = [];
        let currentSearch = '';
        let currentCurrency = '<?php echo $preferredCurrency; ?>';

        // Check if user is logged in (dari PHP)
        const isLoggedIn = <?php echo (isset($_SESSION['user_logged_in']) && $_SESSION['user_logged_in'] === true) ? 'true' : 'false'; ?>;

        // Convert grouped data to flat array
        Object.values(productsData).forEach(category => {
            category.products.forEach(product => {
                allProducts.push(product);
            });
        });

        document.addEventListener('DOMContentLoaded', function() {
            loadCategories();
            setupEventListeners();
        });

        function setupEventListeners() {
            const searchInput = document.getElementById('searchInput');
            let searchTimeout;
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    currentSearch = this.value.toLowerCase();
                    loadCategories();
                }, 300);
            });
        }

        function switchCurrency(currency) {
            currentCurrency = currency;
            
            // Update UI buttons
            document.querySelectorAll('.currency-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Save to session via AJAX
            fetch('products.php?action=set_currency', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({currency: currency})
            });
            
            // Reload categories with new currency
            loadCategories();
        }

        function formatPrice(product) {
            if (currentCurrency === 'MYR') {
                const price = parseFloat(product.min_price_myr || 0);
                if (price === 0) return '<span class="text-gray-500">Harga belum diset</span>';
                return `<span class="price-badge price-badge-myr">MYR</span>RM ${price.toFixed(2)}`;
            } else {
                const price = parseInt(product.min_price_idr || 0);
                if (price === 0) return '<span class="text-gray-500">Harga belum diset</span>';
                return `<span class="price-badge price-badge-idr">IDR</span>Rp ${price.toLocaleString('id-ID')}`;
            }
        }

        function loadCategories() {
            const container = document.getElementById('categoriesContainer');
            const empty = document.getElementById('emptyState');
            
            let displayData;
            
            if (currentSearch) {
                const filtered = allProducts.filter(p => 
                    p.name.toLowerCase().includes(currentSearch)
                );
                
                if (filtered.length === 0) {
                    container.innerHTML = '';
                    empty.classList.remove('hidden');
                    return;
                }
                
                displayData = {};
                filtered.forEach(product => {
                    const slug = product.category_slug;
                    if (!displayData[slug]) {
                        displayData[slug] = {
                            category_name: product.category_name,
                            category_slug: slug,
                            products: []
                        };
                    }
                    displayData[slug].products.push(product);
                });
            } else {
                displayData = productsData;
            }

            empty.classList.add('hidden');
            
            container.innerHTML = Object.values(displayData)
                .map(category => createCategorySection(category))
                .join('');

            initializeSliders();
        }

        // Ubah fungsi createCategorySection menjadi seperti ini:
        function createCategorySection(category) {
            const categoryId = `slider-${category.category_slug}`;
            return `
                <div class="category-section">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-2xl md:text-3xl font-bold text-white">${category.category_name}</h2>
                        <a href="category.php?slug=${category.category_slug}" class="text-brand hover:underline text-sm font-semibold cursor-pointer">
                            Lihat Semua →
                        </a>
                    </div>
                    
                    <div class="slider-container">
                        <button class="slider-btn slider-btn-prev" onclick="slideLeft('${categoryId}')">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                            </svg>
                        </button>
                        
                        <div id="${categoryId}" class="slider-wrapper">
                            ${category.products.map(product => createProductCard(product)).join('')}
                        </div>
                        
                        <button class="slider-btn slider-btn-next" onclick="slideRight('${categoryId}')">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                            </svg>
                        </button>
                    </div>
                </div>
            `;
        }

        function createProductCard(product) {
            let imageUrl = product.image;
            if (imageUrl && !imageUrl.startsWith('http')) {
                if (imageUrl.startsWith('/assets/')) {
                    imageUrl = '/MLR.gamestore' + imageUrl;
                } else if (imageUrl.startsWith('assets/')) {
                    imageUrl = '/MLR.gamestore/' + imageUrl;
                }
            }
            if (!imageUrl) {
                imageUrl = 'https://via.placeholder.com/400x300?text=' + encodeURIComponent(product.name);
            }
            
            const priceText = formatPrice(product);
            
            // CONDITIONAL RENDERING BASED ON LOGIN STATUS
            if (isLoggedIn) {
                // User sudah login - langsung ke product detail
                return `
                    <div class="slider-item">
                        <a href="product-detail.php?id=${product.id}" class="block">
                            <div class="card-gradient rounded-2xl overflow-hidden card-hover cursor-pointer shimmer h-full">
                                <div class="relative">
                                    <img src="${imageUrl}" alt="${product.name}" class="w-full h-48 object-cover" onerror="this.src='https://via.placeholder.com/400x300?text=${encodeURIComponent(product.name)}'">
                                </div>
                                <div class="p-5">
                                    <h3 class="text-white font-bold text-xl mb-2">${product.name}</h3>
                                    <p class="text-gray-400 text-sm mb-4">${product.description || 'Top up game terpercaya'}</p>
                                    <div class="flex items-center justify-between">
                                        <span class="text-brand font-semibold text-sm">Mulai dari ${priceText}</span>
                                        <button class="btn-brand px-4 py-2 rounded-lg text-sm font-semibold transition">
                                            Top Up
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                `;
            } else {
                // User belum login - pakai onclick handler
                return `
                    <div class="slider-item">
                        <div onclick="handleProductClick(${product.id})" class="block cursor-pointer">
                            <div class="card-gradient rounded-2xl overflow-hidden card-hover shimmer h-full">
                                <div class="relative">
                                    <img src="${imageUrl}" alt="${product.name}" class="w-full h-48 object-cover" onerror="this.src='https://via.placeholder.com/400x300?text=${encodeURIComponent(product.name)}'">
                                </div>
                                <div class="p-5">
                                    <h3 class="text-white font-bold text-xl mb-2">${product.name}</h3>
                                    <p class="text-gray-400 text-sm mb-4">${product.description || 'Top up game terpercaya'}</p>
                                    <div class="flex items-center justify-between">
                                        <span class="text-brand font-semibold text-sm">Mulai dari ${priceText}</span>
                                        <button class="btn-brand px-4 py-2 rounded-lg text-sm font-semibold transition">
                                            Top Up
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }
        }

        // Handle product click untuk user yang belum login
        function handleProductClick(productId) {
            if (confirm('Anda harus login terlebih dahulu untuk melakukan pemesanan.\n\nLogin sekarang?')) {
                // Simpan product ID ke session storage
                sessionStorage.setItem('intended_product', productId);
                
                // Redirect ke login
                window.location.href = 'login.php';
            }
        }

        function initializeSliders() {
            document.querySelectorAll('.slider-wrapper').forEach(slider => {
                updateSliderButtons(slider.id);
                slider.addEventListener('scroll', () => updateSliderButtons(slider.id));
            });
        }

        function slideLeft(sliderId) {
            const slider = document.getElementById(sliderId);
            slider.scrollBy({ left: -320, behavior: 'smooth' });
        }

        function slideRight(sliderId) {
            const slider = document.getElementById(sliderId);
            slider.scrollBy({ left: 320, behavior: 'smooth' });
        }

        function updateSliderButtons(sliderId) {
            const slider = document.getElementById(sliderId);
            const container = slider.closest('.slider-container');
            const prevBtn = container.querySelector('.slider-btn-prev');
            const nextBtn = container.querySelector('.slider-btn-next');
            
            prevBtn.disabled = slider.scrollLeft <= 0;
            nextBtn.disabled = slider.scrollLeft >= slider.scrollWidth - slider.clientWidth - 1;
        }
    </script>
</body>
</html>