<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';

// Get current admin info
$admin = getCurrentAdmin();


// Handle API Requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    try {
        $data = json_decode(file_get_contents('php://input'), true);
        
        switch ($_GET['action']) {
            case 'get':
                $stmt = $pdo->query("SELECT * FROM categories ORDER BY created_at DESC");
                $categories = $stmt->fetchAll();
                echo json_encode(['success' => true, 'data' => $categories]);
                break;
                
            case 'create':
                if (!isset($data['name']) || empty(trim($data['name']))) {
                    echo json_encode(['success' => false, 'message' => 'Nama kategori harus diisi']);
                    exit;
                }
                
                $name = trim($data['name']);
                $slug = isset($data['slug']) ? trim($data['slug']) : null;
                
                $checkStmt = $pdo->prepare("SELECT id FROM categories WHERE name = ?");
                $checkStmt->execute([$name]);
                
                if ($checkStmt->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'Kategori dengan nama ini sudah ada']);
                    exit;
                }
                
                $stmt = $pdo->prepare("INSERT INTO categories (name, slug) VALUES (?, ?)");
                $stmt->execute([$name, $slug]);
                
                echo json_encode(['success' => true, 'message' => 'Kategori berhasil ditambahkan', 'id' => $pdo->lastInsertId()]);
                break;
                
            case 'update':
                if (!isset($data['id']) || !isset($data['name']) || empty(trim($data['name']))) {
                    echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
                    exit;
                }
                
                $id = (int)$data['id'];
                $name = trim($data['name']);
                $slug = isset($data['slug']) ? trim($data['slug']) : null;
                
                $checkStmt = $pdo->prepare("SELECT id FROM categories WHERE id = ?");
                $checkStmt->execute([$id]);
                
                if (!$checkStmt->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'Kategori tidak ditemukan']);
                    exit;
                }
                
                $checkNameStmt = $pdo->prepare("SELECT id FROM categories WHERE name = ? AND id != ?");
                $checkNameStmt->execute([$name, $id]);
                
                if ($checkNameStmt->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'Kategori dengan nama ini sudah ada']);
                    exit;
                }
                
                $stmt = $pdo->prepare("UPDATE categories SET name = ?, slug = ? WHERE id = ?");
                $stmt->execute([$name, $slug, $id]);
                
                echo json_encode(['success' => true, 'message' => 'Kategori berhasil diupdate']);
                break;
                
            case 'delete':
                if (!isset($data['id'])) {
                    echo json_encode(['success' => false, 'message' => 'ID kategori tidak valid']);
                    exit;
                }
                
                $id = (int)$data['id'];
                
                $checkStmt = $pdo->prepare("SELECT id FROM categories WHERE id = ?");
                $checkStmt->execute([$id]);
                
                if (!$checkStmt->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'Kategori tidak ditemukan']);
                    exit;
                }
                
                $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->execute([$id]);
                
                echo json_encode(['success' => true, 'message' => 'Kategori berhasil dihapus']);
                break;
                
            default:
                echo json_encode(['success' => false, 'message' => 'Action tidak valid']);
        }
    } catch (PDOException $e) {
        error_log($e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server']);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MLR Game Store - Kelola Kategori</title>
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

        .icon-option {
            width: 60px;
            height: 60px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .icon-option:hover {
            transform: scale(1.1);
        }

        .icon-option.selected {
            background: rgba(244, 63, 94, 0.2) !important;
            border: 2px solid #f43f5e !important;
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
                    <h2 class="text-white text-2xl font-bold">Kelola Kategori</h2>
                    <p class="text-gray-400 text-sm">Atur kategori game dan aplikasi</p>
                </div>
                <button onclick="openCategoryModal()" class="bg-gradient-to-r from-rose-500 to-pink-600 hover:from-rose-600 hover:to-pink-700 text-white px-6 py-3 rounded-xl font-semibold transition-all shadow-lg">
                    <i class="fas fa-plus mr-2"></i> Tambah Kategori
                </button>
            </div>
        </header>

        <div class="p-6">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6" id="categoriesList"></div>
        </div>
    </main>

    <!-- Modal Tambah/Edit Kategori -->
    <div id="categoryModal" class="modal">
        <div class="modal-content">
            <div class="p-6 border-b border-slate-700">
                <div class="flex items-center justify-between">
                    <h3 class="text-white text-xl font-bold" id="modalTitle">Tambah Kategori</h3>
                    <button onclick="closeModal()" class="text-gray-400 hover:text-white">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            <div class="p-6">
                <form id="categoryForm" class="space-y-4">
                    <input type="hidden" id="categoryId">
                    
                    <div>
                        <label class="text-gray-400 text-sm mb-2 block">Nama Kategori</label>
                        <input type="text" id="categoryName" class="w-full bg-slate-700 text-white px-4 py-3 rounded-lg border border-slate-600 focus:border-rose-500 focus:outline-none" placeholder="Contoh: MOBA, Battle Royale, RPG" required>
                    </div>

                    <div>
                        <label class="text-gray-400 text-sm mb-3 block">Pilih Icon Kategori</label>
                        <div class="grid grid-cols-5 gap-3 max-h-96 overflow-y-auto p-2" id="iconGrid"></div>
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
        // Icons available
        const icons = [
            'fa-gamepad', 'fa-crosshairs', 'fa-chess', 'fa-dice', 'fa-puzzle-piece',
            'fa-trophy', 'fa-star', 'fa-crown', 'fa-fire', 'fa-bolt',
            'fa-heart', 'fa-rocket', 'fa-ghost', 'fa-dragon', 'fa-skull',
            'fa-shield', 'fa-sword', 'fa-wand-magic', 'fa-baseball', 'fa-football',
            'fa-basketball', 'fa-volleyball', 'fa-table-tennis', 'fa-dumbbell', 'fa-bicycle',
            'fa-car', 'fa-plane', 'fa-ship', 'fa-train', 'fa-motorcycle'
        ];

        let categories = [];
        let selectedIcon = 'fa-gamepad';
        let editingId = null;

        // Load Categories from Database
        async function loadCategories() {
            const grid = document.getElementById('categoriesList');
            
            try {
                const response = await fetch('?action=get', {
                    method: 'POST'
                });
                const data = await response.json();
                
                if (data.success) {
                    categories = data.data;
                    
                    if (categories.length === 0) {
                        grid.innerHTML = `
                            <div class="col-span-full text-center py-12">
                                <i class="fas fa-tags text-gray-600 text-5xl mb-4"></i>
                                <p class="text-gray-400">Belum ada kategori. Tambahkan kategori pertama Anda!</p>
                            </div>
                        `;
                        return;
                    }

                    grid.innerHTML = categories.map(c => `
                        <div class="stat-card rounded-2xl p-6">
                            <div class="flex items-center space-x-4 mb-4">
                                <div class="w-12 h-12 bg-gradient-to-br from-rose-500 to-pink-600 rounded-xl flex items-center justify-center">
                                    <i class="fas ${c.slug || 'fa-gamepad'} text-white text-xl"></i>
                                </div>
                                <div>
                                    <h4 class="text-white font-bold">${c.name}</h4>
                                    <p class="text-gray-400 text-sm text-xs"><i class="fas ${c.slug}"></i> Icon Class</p>
                                </div>
                            </div>
                            <div class="flex space-x-2">
                                <button onclick="editCategory(${c.id})" class="flex-1 bg-slate-700 hover:bg-slate-600 text-gray-300 hover:text-white px-4 py-2 rounded-lg transition-all">
                                    <i class="fas fa-edit mr-1"></i> Edit
                                </button>
                                <button onclick="deleteCategory(${c.id})" class="bg-red-500 bg-opacity-20 hover:bg-opacity-30 text-red-400 hover:text-red-300 px-4 py-2 rounded-lg transition-all">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    `).join('');
                } else {
                    showNotification(data.message || 'Gagal memuat kategori', 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showNotification('Terjadi kesalahan saat memuat kategori', 'error');
            }
        }

        // Load Icons Grid
        function loadIconsGrid() {
            const grid = document.getElementById('iconGrid');
            grid.innerHTML = icons.map(icon => `
                <div onclick="selectIcon('${icon}')" class="icon-option bg-slate-700 rounded-lg flex items-center justify-center border-2 border-transparent ${icon === selectedIcon ? 'selected' : ''}" data-icon="${icon}">
                    <i class="fas ${icon} text-white text-xl"></i>
                </div>
            `).join('');
        }

        // Select Icon
        function selectIcon(icon) {
            selectedIcon = icon;
            document.querySelectorAll('.icon-option').forEach(el => {
                el.classList.remove('selected');
                if (el.dataset.icon === icon) {
                    el.classList.add('selected');
                }
            });
        }

        // Open Modal
        function openCategoryModal() {
            editingId = null;
            selectedIcon = 'fa-gamepad';
            document.getElementById('modalTitle').textContent = 'Tambah Kategori';
            document.getElementById('categoryForm').reset();
            document.getElementById('categoryId').value = '';
            loadIconsGrid();
            document.getElementById('categoryModal').classList.add('active');
        }

        // Edit Category
        function editCategory(id) {
            const category = categories.find(c => c.id === id);
            if (!category) return;

            editingId = id;
            selectedIcon = category.slug || 'fa-gamepad';
            document.getElementById('modalTitle').textContent = 'Edit Kategori';
            document.getElementById('categoryId').value = id;
            document.getElementById('categoryName').value = category.name;
            loadIconsGrid();
            document.getElementById('categoryModal').classList.add('active');
        }

        // Delete Category
        async function deleteCategory(id) {
            const category = categories.find(c => c.id === id);
            if (!category) return;

            if (!confirm(`Yakin ingin menghapus kategori "${category.name}"?\nSemua produk dengan kategori ini akan terpengaruh.`)) {
                return;
            }

            try {
                const response = await fetch('?action=delete', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ id: id })
                });

                const data = await response.json();

                if (data.success) {
                    showNotification('Kategori berhasil dihapus!', 'success');
                    loadCategories();
                } else {
                    showNotification(data.message || 'Gagal menghapus kategori', 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showNotification('Terjadi kesalahan saat menghapus kategori', 'error');
            }
        }

        // Form Submit
        document.getElementById('categoryForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const name = document.getElementById('categoryName').value.trim();
            
            if (!name) {
                showNotification('Nama kategori harus diisi!', 'error');
                return;
            }

            const formData = {
                name: name,
                slug: selectedIcon
            };

            try {
                let response;
                
                if (editingId) {
                    // Update existing category
                    formData.id = editingId;
                    response = await fetch('?action=update', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(formData)
                    });
                } else {
                    // Add new category
                    response = await fetch('?action=create', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(formData)
                    });
                }

                const data = await response.json();

                if (data.success) {
                    showNotification(editingId ? 'Kategori berhasil diupdate!' : 'Kategori berhasil ditambahkan!', 'success');
                    loadCategories();
                    closeModal();
                } else {
                    showNotification(data.message || 'Terjadi kesalahan', 'error');
                }
            } catch (error) {
                console.error('Error:', error);
                showNotification('Terjadi kesalahan saat menyimpan kategori', 'error');
            }
        });

        // Close Modal
        function closeModal() {
            document.getElementById('categoryModal').classList.remove('active');
            document.getElementById('categoryForm').reset();
            editingId = null;
        }

        // Show Notification
        function showNotification(message, type = 'success') {
            const bgColor = type === 'success' ? 'bg-emerald-500' : 'bg-red-500';
            const notification = document.createElement('div');
            notification.className = `fixed top-6 right-6 ${bgColor} text-white px-6 py-4 rounded-lg shadow-lg z-50 transform transition-all duration-300`;
            notification.innerHTML = `
                <div class="flex items-center space-x-3">
                    <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} text-xl"></i>
                    <span class="font-semibold">${message}</span>
                </div>
            `;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.style.opacity = '0';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Close modal when clicking outside
        document.getElementById('categoryModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Initialize
        loadCategories();
    </script>

</body>
</html>