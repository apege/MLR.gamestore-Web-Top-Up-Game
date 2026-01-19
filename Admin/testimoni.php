<?php
    // Admin/testimoni.php
    require_once __DIR__ . '/../config/auth.php';
    require_once __DIR__ . '/../config/database.php';

    // Get current admin info
    $admin = getCurrentAdmin();

    // Handle file upload
    function uploadTestimonialImage($file) {
        $targetDir = __DIR__ . "/../uploads/testimonials/";
        
        if (!file_exists($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        
        $fileExtension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
        $allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (!in_array($fileExtension, $allowedTypes)) {
            throw new Exception("Format file tidak didukung. Gunakan JPG, PNG, GIF, atau WEBP.");
        }
        
        if ($file["size"] > 5000000) {
            throw new Exception("Ukuran file terlalu besar. Maksimal 5MB.");
        }
        
        $fileName = uniqid() . '_' . time() . '.' . $fileExtension;
        $targetFile = $targetDir . $fileName;
        
        if (move_uploaded_file($file["tmp_name"], $targetFile)) {
            return '../uploads/testimonials/' . $fileName;
        } else {
            throw new Exception("Gagal mengupload file.");
        }
    }

    // Handle AJAX requests
    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        
        $action = $_GET['action'] ?? '';
        
        // Get all testimonials
        if ($action === 'get_all') {
            try {
                $filter = $_GET['filter'] ?? 'all';
                $search = $_GET['search'] ?? '';
                
                $query = "SELECT t.*, u.name as user_name, u.email as user_email,
                         o.order_code, p.name as product_name
                         FROM testimonials t
                         LEFT JOIN users u ON t.user_id = u.id
                         LEFT JOIN orders o ON t.order_id = o.id
                         LEFT JOIN products p ON o.product_id = p.id
                         WHERE 1=1";
                
                $params = [];
                
                if ($filter !== 'all') {
                    $query .= " AND t.rating = ?";
                    $params[] = (int)$filter;
                }
                
                if ($search) {
                    $searchTerm = '%' . $search . '%';
                    $query .= " AND (u.name LIKE ? OR t.message LIKE ? OR p.name LIKE ?)";
                    $params[] = $searchTerm;
                    $params[] = $searchTerm;
                    $params[] = $searchTerm;
                }
                
                $query .= " ORDER BY t.created_at DESC";
                
                $stmt = $pdo->prepare($query);
                $stmt->execute($params);
                $testimonials = $stmt->fetchAll();
                
                echo json_encode([
                    'success' => true,
                    'data' => $testimonials
                ]);
            } catch (PDOException $e) {
                error_log($e->getMessage());
                echo json_encode([
                    'success' => false,
                    'message' => 'Gagal memuat data testimoni'
                ]);
            }
            exit;
        }
        
        // Get stats
        if ($action === 'get_stats') {
            try {
                $totalQuery = "SELECT COUNT(*) as total FROM testimonials";
                $totalStmt = $pdo->query($totalQuery);
                $total = $totalStmt->fetch()['total'];
                
                $avgQuery = "SELECT AVG(rating) as avg_rating FROM testimonials";
                $avgStmt = $pdo->query($avgQuery);
                $avgRating = round($avgStmt->fetch()['avg_rating'], 1);
                
                $ratingCounts = [];
                for ($i = 5; $i >= 1; $i--) {
                    $query = "SELECT COUNT(*) as count FROM testimonials WHERE rating = $i";
                    $stmt = $pdo->query($query);
                    $ratingCounts[$i] = $stmt->fetch()['count'];
                }
                
                echo json_encode([
                    'success' => true,
                    'data' => [
                        'total' => $total,
                        'avg_rating' => $avgRating,
                        'rating_counts' => $ratingCounts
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
    }

    // Handle POST requests
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        
        try {
            $action = $_POST['action'] ?? '';
            
            // Add new testimonial
            if ($action === 'add') {
                $userName = $_POST['user_name'] ?? '';
                $productName = $_POST['product_name'] ?? '';
                $rating = (int)($_POST['rating'] ?? 5);
                $message = $_POST['message'] ?? '';
                $proofImage = '';
                
                if (empty($userName) || empty($productName) || empty($message)) {
                    throw new Exception('Semua field wajib diisi');
                }
                
                // Handle image upload
                if (isset($_FILES['proof_image']) && $_FILES['proof_image']['error'] === UPLOAD_ERR_OK) {
                    $proofImage = uploadTestimonialImage($_FILES['proof_image']);
                }
                
                // Prepare custom message with metadata
                // Prepare custom message with metadata
                $displayMessage = json_encode([
                    'user_name' => $userName,
                    'product_name' => $productName,
                    'message' => $message,
                    'is_admin_created' => true
                ]);
                
                // Check if dummy admin user exists, if not create one
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = 'dummy.admin@mlrgamestore.local'");
                $stmt->execute();
                $dummyUser = $stmt->fetch();
                
                if (!$dummyUser) {
                    // Create dummy user for admin testimonials with minimal required fields
                    // Note: Adjust 'customer' if your role enum uses different values
                    $dummyPassword = password_hash(uniqid(), PASSWORD_DEFAULT); // Random unused password
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO users (name, email, password, created_at) 
                        VALUES ('Admin Testimonial', 'dummy.admin@mlrgamestore.local', ?, NOW())
                    ");
                    $stmt->execute([$dummyPassword]);
                    $userId = $pdo->lastInsertId();
                } else {
                    $userId = $dummyUser['id'];
                }
                
                // Create dummy order for admin testimonial
                $orderCode = 'ADMIN-' . strtoupper(uniqid());
                $stmt = $pdo->prepare("
                    INSERT INTO orders (order_code, user_id, product_id, price, status, created_at)
                    VALUES (?, ?, 1, 0, 'success', NOW())
                ");
                $stmt->execute([$orderCode, $userId]);
                $orderId = $pdo->lastInsertId();
                
                // Insert testimonial with dummy user
                $stmt = $pdo->prepare("
                    INSERT INTO testimonials (user_id, order_id, message, rating, proof_image, created_at)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([$userId, $orderId, $displayMessage, $rating, $proofImage]);
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Testimoni berhasil ditambahkan'
                ]);
            }
            
            // Delete testimonial
            elseif ($action === 'delete') {
                $id = (int)($_POST['id'] ?? 0);
                
                if (!$id) {
                    throw new Exception('ID tidak valid');
                }
                
                // Get image path first
                $stmt = $pdo->prepare("SELECT proof_image FROM testimonials WHERE id = ?");
                $stmt->execute([$id]);
                $testimonial = $stmt->fetch();
                
                // Delete from database
                $stmt = $pdo->prepare("DELETE FROM testimonials WHERE id = ?");
                $stmt->execute([$id]);
                
                // Delete image file if exists
                if ($testimonial && $testimonial['proof_image']) {
                    $filePath = __DIR__ . '/../' . $testimonial['proof_image'];
                    if (file_exists($filePath)) {
                        unlink($filePath);
                    }
                }
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Testimoni berhasil dihapus'
                ]);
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
    <title>Kelola Testimoni - MLR Game Store</title>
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

        .testimonial-card {
            background: #1e293b;
            border: 1px solid rgba(255, 255, 255, 0.05);
            transition: all 0.3s ease;
        }

        .testimonial-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.3);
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

        .star-rating {
            display: flex;
            gap: 4px;
        }

        .star {
            color: #64748b;
            cursor: pointer;
            transition: all 0.2s;
        }

        .star.active,
        .star:hover {
            color: #fbbf24;
        }

        .image-preview {
            max-width: 100%;
            max-height: 300px;
            object-fit: contain;
            border-radius: 12px;
            margin-top: 12px;
        }

        .filter-btn {
            transition: all 0.3s ease;
        }

        .filter-btn.active {
            background: linear-gradient(90deg, #f43f5e 0%, #ec4899 100%);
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
                    <h2 class="text-white text-2xl font-bold mb-1">Kelola Testimoni</h2>
                    <p class="text-gray-400 text-sm">Kelola testimoni pelanggan dan upload testimoni custom</p>
                </div>
                <button onclick="openAddModal()" class="bg-gradient-to-r from-rose-500 to-pink-600 hover:from-rose-600 hover:to-pink-700 text-white px-6 py-3 rounded-xl font-semibold transition-all shadow-lg">
                    <i class="fas fa-plus mr-2"></i> Tambah Testimoni
                </button>
            </div>
        </header>

        <div class="p-6">
            <!-- Stats Grid -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <div class="stat-card rounded-2xl p-6">
                    <div class="flex items-start justify-between mb-4">
                        <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-cyan-500 rounded-xl flex items-center justify-center">
                            <i class="fas fa-comment-dots text-white text-xl"></i>
                        </div>
                    </div>
                    <p class="text-gray-400 text-sm mb-1">Total Testimoni</p>
                    <h3 id="statTotal" class="text-white text-3xl font-bold mb-1">
                        <span class="loading"></span>
                    </h3>
                    <p class="text-gray-500 text-xs">Semua testimoni</p>
                </div>

                <div class="stat-card rounded-2xl p-6">
                    <div class="flex items-start justify-between mb-4">
                        <div class="w-12 h-12 bg-gradient-to-br from-amber-500 to-orange-500 rounded-xl flex items-center justify-center">
                            <i class="fas fa-star text-white text-xl"></i>
                        </div>
                    </div>
                    <p class="text-gray-400 text-sm mb-1">Rating Rata-rata</p>
                    <h3 id="statAvgRating" class="text-white text-3xl font-bold mb-1">
                        <span class="loading"></span>
                    </h3>
                    <p class="text-gray-500 text-xs">Dari semua testimoni</p>
                </div>

                <div class="stat-card rounded-2xl p-6">
                    <div class="flex items-start justify-between mb-4">
                        <div class="w-12 h-12 bg-gradient-to-br from-emerald-500 to-green-500 rounded-xl flex items-center justify-center">
                            <i class="fas fa-trophy text-white text-xl"></i>
                        </div>
                    </div>
                    <p class="text-gray-400 text-sm mb-1">Rating Tertinggi</p>
                    <div id="ratingBreakdown" class="mt-3">
                        <span class="loading"></span>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="flex flex-wrap items-center gap-3 mb-6">
                <button onclick="filterTestimonials('all')" class="filter-btn active px-4 py-2 rounded-lg bg-slate-800 text-white text-sm font-semibold" data-filter="all">
                    Semua
                </button>
                <button onclick="filterTestimonials('5')" class="filter-btn px-4 py-2 rounded-lg bg-slate-800 text-white text-sm font-semibold" data-filter="5">
                    ⭐ 5 Bintang
                </button>
                <button onclick="filterTestimonials('4')" class="filter-btn px-4 py-2 rounded-lg bg-slate-800 text-white text-sm font-semibold" data-filter="4">
                    ⭐ 4 Bintang
                </button>
                <button onclick="filterTestimonials('3')" class="filter-btn px-4 py-2 rounded-lg bg-slate-800 text-white text-sm font-semibold" data-filter="3">
                    ⭐ 3 Bintang
                </button>
                <button onclick="filterTestimonials('2')" class="filter-btn px-4 py-2 rounded-lg bg-slate-800 text-white text-sm font-semibold" data-filter="2">
                    ⭐ 2 Bintang
                </button>
                <button onclick="filterTestimonials('1')" class="filter-btn px-4 py-2 rounded-lg bg-slate-800 text-white text-sm font-semibold" data-filter="1">
                    ⭐ 1 Bintang
                </button>
                
                <div class="ml-auto">
                    <input type="text" id="searchInput" placeholder="Cari testimoni..." class="px-4 py-2 bg-slate-800 text-white rounded-lg border border-slate-700 focus:border-rose-500 focus:outline-none" onkeyup="searchTestimonials()">
                </div>
            </div>

            <!-- Testimonials Grid -->
            <div id="testimonialsGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <div class="col-span-full text-center py-8">
                    <div class="loading mx-auto"></div>
                    <p class="text-gray-400 mt-3">Loading data...</p>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal Add Testimonial -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <div class="p-6 border-b border-slate-700">
                <div class="flex items-center justify-between">
                    <h3 class="text-white text-xl font-bold">Tambah Testimoni Baru</h3>
                    <button onclick="closeAddModal()" class="text-gray-400 hover:text-white">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            <form id="addTestimonialForm" class="p-6" enctype="multipart/form-data">
                <div class="space-y-4">
                    <div>
                        <label class="text-gray-400 text-sm block mb-2">Nama Customer</label>
                        <input type="text" name="user_name" required class="w-full px-4 py-3 bg-slate-800 text-white rounded-lg border border-slate-700 focus:border-rose-500 focus:outline-none" placeholder="Contoh: John Doe">
                    </div>

                    <div>
                        <label class="text-gray-400 text-sm block mb-2">Nama Produk/Game</label>
                        <input type="text" name="product_name" required class="w-full px-4 py-3 bg-slate-800 text-white rounded-lg border border-slate-700 focus:border-rose-500 focus:outline-none" placeholder="Contoh: Mobile Legends">
                    </div>

                    <div>
                        <label class="text-gray-400 text-sm block mb-2">Rating</label>
                        <div class="star-rating" id="addRatingStars">
                            <i class="fas fa-star star text-2xl" data-rating="1"></i>
                            <i class="fas fa-star star text-2xl" data-rating="2"></i>
                            <i class="fas fa-star star text-2xl" data-rating="3"></i>
                            <i class="fas fa-star star text-2xl" data-rating="4"></i>
                            <i class="fas fa-star star text-2xl" data-rating="5"></i>
                        </div>
                        <input type="hidden" name="rating" id="addRatingInput" value="5">
                    </div>

                    <div>
                        <label class="text-gray-400 text-sm block mb-2">Pesan Testimoni</label>
                        <textarea name="message" required rows="4" class="w-full px-4 py-3 bg-slate-800 text-white rounded-lg border border-slate-700 focus:border-rose-500 focus:outline-none" placeholder="Tulis testimoni..."></textarea>
                    </div>

                    <div>
                        <label class="text-gray-400 text-sm block mb-2">Upload Gambar (Opsional)</label>
                        <input type="file" name="proof_image" accept="image/*" class="w-full px-4 py-3 bg-slate-800 text-white rounded-lg border border-slate-700 focus:border-rose-500 focus:outline-none file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-rose-500 file:text-white file:cursor-pointer" onchange="previewImage(this)">
                        <div id="imagePreview"></div>
                    </div>

                    <button type="submit" class="w-full bg-gradient-to-r from-rose-500 to-pink-600 hover:from-rose-600 hover:to-pink-700 text-white px-6 py-3 rounded-lg font-semibold transition-all">
                        <i class="fas fa-save mr-2"></i> Simpan Testimoni
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    let currentFilter = 'all';
    let currentSearch = '';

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
            { from: 'http://localhost/uploads/testimonials/', to: '/MLR.gamestore/uploads/testimonials/' },
            { from: '/uploads/testimonials/', to: '/MLR.gamestore/uploads/testimonials/' },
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
            }
        }
        
        return path;
    }

    // Load Stats
    async function loadStats() {
        try {
            const response = await fetch('?ajax=1&action=get_stats');
            const data = await response.json();
            
            if (data.success) {
                document.getElementById('statTotal').textContent = data.data.total;
                document.getElementById('statAvgRating').innerHTML = `${data.data.avg_rating} <i class="fas fa-star text-amber-400 text-xl ml-1"></i>`;
                
                let breakdown = '';
                for (let i = 5; i >= 1; i--) {
                    breakdown += `
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="text-gray-400">${i} ⭐</span>
                            <span class="text-white font-semibold">${data.data.rating_counts[i] || 0}</span>
                        </div>
                    `;
                }
                document.getElementById('ratingBreakdown').innerHTML = breakdown;
            }
        } catch (error) {
            console.error('Error loading stats:', error);
        }
    }

    // Load Testimonials
    async function loadTestimonials() {
        try {
            const response = await fetch(`?ajax=1&action=get_all&filter=${currentFilter}&search=${encodeURIComponent(currentSearch)}`);
            const data = await response.json();
            
            const grid = document.getElementById('testimonialsGrid');
            
            if (data.success && data.data.length > 0) {
                grid.innerHTML = data.data.map(t => {
                    let displayData;
                    try {
                        // Try to parse as JSON first
                        const parsed = JSON.parse(t.message);
                        if (parsed.user_name && parsed.message) {
                            displayData = parsed;
                        } else {
                            throw new Error('Invalid JSON structure');
                        }
                    } catch {
                        // If not JSON or invalid, use fallback
                        displayData = {
                            user_name: t.user_name || 'Customer',
                            product_name: t.product_name || 'Product',
                            message: t.message,
                            is_admin_created: false
                        };
                    }
                    
                    const stars = '⭐'.repeat(t.rating);
                    const image = fixImagePath(t.proof_image);
                    const isAdminCreated = displayData.is_admin_created ? '<span class="text-xs bg-rose-500 bg-opacity-20 text-rose-400 px-2 py-1 rounded ml-2">Admin</span>' : '';
                    
                    return `
                        <div class="testimonial-card rounded-2xl p-6">
                            <div class="flex items-start justify-between mb-4">
                                <div>
                                    <h4 class="text-white font-bold flex items-center">
                                        ${displayData.user_name}
                                        ${isAdminCreated}
                                    </h4>
                                    <p class="text-gray-400 text-sm">${displayData.product_name}</p>
                                </div>
                                <button onclick="deleteTestimonial(${t.id})" class="text-red-400 hover:text-red-300">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                            
                            <div class="mb-3">
                                <span class="text-amber-400 text-lg">${stars}</span>
                            </div>
                            
                            <p class="text-gray-300 text-sm mb-4">"${displayData.message}"</p>
                            
                            ${image ? `
                                <img src="${image}" class="w-full h-40 object-cover rounded-lg mb-3" 
                                     onerror="this.style.display='none'"
                                     alt="Proof">
                            ` : ''}
                            
                            <p class="text-gray-500 text-xs">${new Date(t.created_at).toLocaleDateString('id-ID')}</p>
                        </div>
                    `;
                }).join('');
            } else {
                grid.innerHTML = `
                    <div class="col-span-full text-center py-12">
                        <i class="fas fa-comment-slash text-5xl text-gray-600 mb-4"></i>
                        <p class="text-gray-400">Tidak ada testimoni ditemukan</p>
                    </div>
                `;
            }
        } catch (error) {
            console.error('Error loading testimonials:', error);
        }
    }

    // Filter Testimonials
    function filterTestimonials(filter) {
        currentFilter = filter;
        
        document.querySelectorAll('.filter-btn').forEach(btn => {
            btn.classList.remove('active');
        });
        
        document.querySelector(`[data-filter="${filter}"]`).classList.add('active');
        
        loadTestimonials();
    }

    // Search Testimonials
    function searchTestimonials() {
        currentSearch = document.getElementById('searchInput').value;
        loadTestimonials();
    }

    // Open Add Modal
    function openAddModal() {
        document.getElementById('addModal').classList.add('active');
        initStarRating();
    }

    // Close Add Modal
    function closeAddModal() {
        document.getElementById('addModal').classList.remove('active');
        document.getElementById('addTestimonialForm').reset();
        document.getElementById('imagePreview').innerHTML = '';
    }

    // Init Star Rating
    function initStarRating() {
        const stars = document.querySelectorAll('#addRatingStars .star');
        const input = document.getElementById('addRatingInput');
        
        stars.forEach(star => {
            star.addEventListener('click', function() {
                const rating = this.dataset.rating;
                input.value = rating;
                
                stars.forEach(s => {
                    s.classList.remove('active');
                    if (s.dataset.rating <= rating) {
                        s.classList.add('active');
                    }
                });
            });
        });
        
        // Set default 5 stars
        stars.forEach(s => s.classList.add('active'));
    }

    // Preview Image
    function previewImage(input) {
        const preview = document.getElementById('imagePreview');
        
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                preview.innerHTML = `<img src="${e.target.result}" class="image-preview">`;
            };
            
            reader.readAsDataURL(input.files[0]);
        } else {
            preview.innerHTML = '';
        }
    }

    // Submit Add Testimonial
    document.getElementById('addTestimonialForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        formData.append('ajax', '1');
        formData.append('action', 'add');
        
        try {
            const response = await fetch('', {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            
            if (data.success) {
                alert('✅ ' + data.message);
                closeAddModal();
                loadStats();
                loadTestimonials();
            } else {
                alert('❌ ' + data.message);
            }
        } catch (error) {
            console.error('Error:', error);
            alert('Terjadi kesalahan');
        }
    });

    // Delete Testimonial
    async function deleteTestimonial(id) {
        if (!confirm('Yakin ingin menghapus testimoni ini?')) return;
        
        try {
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', 'delete');
            formData.append('id', id);
            
            const response = await fetch('', {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            
            if (data.success) {
                alert('✅ ' + data.message);
                loadStats();
                loadTestimonials();
            } else {
                alert('❌ ' + data.message);
            }
        } catch (error) {
            console.error('Error:', error);
            alert('Terjadi kesalahan');
        }
    }

    // Initialize
    loadStats();
    loadTestimonials();
    
    // Auto refresh every 30 seconds
    setInterval(() => {
        loadStats();
        loadTestimonials();
    }, 30000);
    </script>
</body>
</html>