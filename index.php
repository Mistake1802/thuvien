<?php
session_start();
require_once 'config.php';

$login_error = '';

// --- XỬ LÝ ĐĂNG NHẬP TỪ MODAL ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['login_action'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    $stmt = $pdo->prepare("SELECT * FROM Users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $login_ok = false;

    if ($user) {
        $dbPassword = $user['password'];

        // Trường hợp 1: mật khẩu đã được mã hóa bằng password_hash()
        if (password_verify($password, $dbPassword)) {
            $login_ok = true;
        }
        // Trường hợp 2: dữ liệu cũ vẫn còn lưu mật khẩu thường
        // Nếu đúng, cho đăng nhập và tự động mã hóa lại mật khẩu đó
        elseif ($password === $dbPassword) {
            $login_ok = true;

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $update = $pdo->prepare("UPDATE Users SET password = ? WHERE id = ?");
            $update->execute([$hashedPassword, $user['id']]);
        }
    }

    if ($login_ok) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        
        if ($user['role'] === 'admin') { header("Location: indexadmin.php"); exit; } 
        elseif ($user['role'] === 'librarian') { header("Location: indexlibrarian.php"); exit; } 
        else { header("Location: index.php"); exit; }
    } else {
        $login_error = "Tài khoản hoặc mật khẩu không chính xác!";
    }

}
$unread_count = 0;

if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'student') {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$_SESSION['user_id']]);
    $unread_count = (int)$stmt->fetchColumn();
}
// --- LẤY DỮ LIỆU SÁCH TỪ DATABASE ---
$stmt = $pdo->query("SELECT * FROM Books ORDER BY id DESC");
$books_db = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($books_db as &$book) {
    $book['image_url'] = !empty($book['image_url']) && trim($book['image_url']) !== ''
        ? $book['image_url']
        : 'img/default.png';
}
unset($book);
$books_json = json_encode($books_db, JSON_UNESCAPED_UNICODE);
?>

<!DOCTYPE html>
<html lang="vi" dir="ltr">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
    <title>Thư viện Số| Hệ thống Tra cứu Học liệu Đại học</title>
    
    <link rel="shortcut icon" href="https://qnu.edu.vn/favicon.ico" type="image/vnd.microsoft.icon" />
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" />
    
    <style type="text/css">
        :root {
            --qnu-blue: #0054a6;
            --qnu-blue-dark: #003d7a;
            --qnu-gold: #ffc107;
            --qnu-bg: #f4f7f6;
            --shadow: 0 4px 20px rgba(0,0,0,0.08);
        }

        body { font-family: 'Roboto', sans-serif; background-color: var(--qnu-bg); color: #444; overflow-x: hidden; }

        .qnu-header { background: white; border-top: 5px solid var(--qnu-blue); padding: 15px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .university-name { color: var(--qnu-blue); font-weight: 900; font-size: 1.4rem; text-transform: uppercase; }
        .library-name { color: #ce1126; font-weight: 600; font-size: 1.1rem; }
        .top-marquee { background: var(--qnu-blue-dark); color: white; padding: 7px 0; font-size: 13px; border-bottom: 3px solid var(--qnu-gold); }

        .search-container { background: linear-gradient(135deg, var(--qnu-blue) 0%, #007bff 100%); padding: 60px 0; }
        .main-search-input { height: 65px; border-radius: 50px !important; border: none; padding-left: 30px; font-size: 1.15rem; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
        .btn-search-trigger { border-radius: 50px !important; padding: 0 40px; background: var(--qnu-gold); color: var(--qnu-blue-dark); font-weight: 800; border: none; transition: 0.3s; }

        .sidebar-card { background: white; border-radius: 15px; overflow: hidden; box-shadow: var(--shadow); border: none; margin-bottom: 25px; }
        .sidebar-header { background: linear-gradient(to right, var(--qnu-blue-dark), var(--qnu-blue)); color: white; padding: 18px; font-weight: 700; text-transform: uppercase; font-size: 14px; }
        .list-group-item { padding: 14px 20px; border: none; font-size: 14px; cursor: pointer; transition: 0.3s; }
        .list-group-item.active { background-color: var(--qnu-blue) !important; color: white !important; }

        .book-card { background: white; border-radius: 16px; border: 1px solid rgba(0,0,0,0.06); transition: transform 0.28s ease, box-shadow 0.28s ease; cursor: pointer; height: 100%; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; }
        .book-card:hover { transform: translateY(-8px); box-shadow: 0 18px 40px rgba(0,0,0,0.10); border-color: rgba(0,84,166,0.12); }
        .book-img-box { aspect-ratio: 2/3; overflow: hidden; background: linear-gradient(180deg,#fbfdff,#f0f6ff); display:flex; align-items:center; justify-content:center; padding:8px; border-radius:12px; }
        .book-img-box img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.35s ease; border-radius:10px; }
        .book-card:hover .book-img-box img { transform: scale(1.02); }
        /* Author single-line truncation */
        .author-line { font-size: 12px; height: 20px; line-height: 20px; overflow: hidden; }
        .author-text { display: inline-block; max-width: 100%; vertical-align: middle; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        
        .info-content-fade { animation: fadeIn 0.5s ease-in-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        /* Style phân trang */
        .pagination .page-link { color: var(--qnu-blue); border-radius: 8px; margin: 0 3px; font-weight: 500; }
        .pagination .page-item.active .page-link { background-color: var(--qnu-blue); border-color: var(--qnu-blue); color: white; }
        .pagination .page-item.disabled .page-link { color: #6c757d; background-color: transparent; border-color: transparent; }

        footer { background: #0f172a; color: #fff; padding: 40px 0 0 0; border-top: 4px solid var(--qnu-gold); }
        .footer-container { max-width: 1140px; margin: 0 auto; padding: 0 15px; }
        .map-wrapper { width: 100%; height: 220px; border-radius: 10px; overflow: hidden; border: 1px solid #334155; margin-top: 20px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); }
    </style>
</head>
<body>

    <div class="top-marquee">
        <div class="container"><marquee behavior="scroll" direction="left">Chào mừng bạn đến với Thư viện Số</marquee></div>
    </div>

    <?php if($login_error != ''): ?>
        <div class="alert alert-danger text-center m-0 rounded-0" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i> <?php echo $login_error; ?>
        </div>
    <?php endif; ?>

<header class="qnu-header sticky-top">
    <div class="container d-flex justify-content-between align-items-center">
        
        <!-- LOGO + TÊN WEB -->
        <div onclick="location.href='index.php'" style="cursor: pointer; display: flex; align-items: center;">
            <img src="images/qnu_logo.png" alt="Logo thư viện" style="height: 65px;">
            <div class="ms-3 d-none d-md-block">
                <h1 class="university-name m-0">Thư Viện Số</h1>
                <div class="library-name">TRUNG TÂM SỐ VÀ HỌC LIỆU</div>
            </div>
        </div>

        <!-- KHU VỰC ĐĂNG NHẬP / TÀI KHOẢN -->
        <div id="auth-zone">
            <?php if(!isset($_SESSION['username'])): ?>

                <button 
                    class="btn btn-primary btn-sm rounded-pill px-4" 
                    data-bs-toggle="modal" 
                    data-bs-target="#loginModal">
                    <i class="bi bi-box-arrow-in-right me-1"></i>
                    Đăng nhập
                </button>

            <?php else: ?>

                <div class="d-flex align-items-center flex-wrap gap-2">

                    <?php if(($_SESSION['role'] ?? '') === 'student'): ?>
                        <a href="notifications.php" 
                           class="btn btn-outline-warning btn-sm rounded-pill position-relative">
                            <i class="bi bi-bell-fill me-1"></i>
                            Thông báo

                            <?php if(isset($unread_count) && $unread_count > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                    <?php echo $unread_count; ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>

                    <span class="fw-bold text-primary small">
                        <i class="bi bi-person-circle"></i>
                        <?php echo htmlspecialchars($_SESSION['username']); ?>
                    </span>

                    <?php if(($_SESSION['role'] ?? '') === 'student'): ?>
                        <a href="profile.php" class="btn btn-outline-primary btn-sm rounded-pill">
                            <i class="bi bi-bookmark me-1"></i>
                            Cá nhân
                        </a>
                    <?php elseif(($_SESSION['role'] ?? '') === 'librarian'): ?>
                        <a href="indexlibrarian.php" class="btn btn-outline-primary btn-sm rounded-pill">
                            <i class="bi bi-person-badge me-1"></i>
                            Trang thủ thư
                        </a>
                    <?php elseif(($_SESSION['role'] ?? '') === 'admin'): ?>
                        <a href="indexadmin.php" class="btn btn-outline-primary btn-sm rounded-pill">
                            <i class="bi bi-shield-lock me-1"></i>
                            Trang admin
                        </a>
                    <?php endif; ?>

                    <a href="logout.php" class="btn btn-danger btn-sm rounded-pill">
                        <i class="bi bi-box-arrow-right me-1"></i>
                        Thoát
                    </a>

                </div>

            <?php endif; ?>
        </div>
    </div>
</header>

    <section class="search-container text-center" id="search-section">
        <div class="container">
            <h2 class="text-white fw-bold mb-4">HỆ THỐNG TRA CỨU TÀI LIỆU TRỰC TUYẾN</h2>
            <div class="input-group mx-auto shadow-lg" style="max-width: 850px; border-radius: 50px;">
                <input type="text" id="master-search-input" class="form-control main-search-input" placeholder="Tìm tên sách, tác giả, thể loại..." onkeyup="if(event.key === 'Enter') executeGlobalSearch()">
                <button class="btn btn-search-trigger" onclick="executeGlobalSearch()">TÌM KIẾM</button>
            </div>
        </div>
    </section>

    <main class="container py-5">
        <div class="row">
            <aside class="col-lg-3 mb-4">
                <div class="sidebar-card shadow-sm">
                    <div class="sidebar-header">Phân loại học liệu</div>
                    <div class="list-group list-group-flush" id="main-nav-group">
                        <button class="list-group-item list-group-item-action active" onclick="loadContent('all', this)">📚 Tất cả tài liệu</button>
                        <button class="list-group-item list-group-item-action" onclick="loadContent('physical', this)">📘 Tài liệu vật lí</button>
                        <button class="list-group-item list-group-item-action" onclick="loadContent('ebook', this)">📱 Tài liệu điện tử</button>
                        <button class="list-group-item list-group-item-action" onclick="showStaticInfo('rules', this)">📜 Nội quy</button>
                    </div>
                </div>

                <div class="sidebar-card p-4 text-center mt-4">
                    <h6 class="fw-bold text-primary mb-3">HỖ TRỢ TRỰC TUYẾN</h6>
                    <a href="https://m.me/qnu" target="_blank" class="btn btn-sm btn-info w-100 text-white rounded-pill"><i class="bi bi-chat-dots-fill"></i> Chat với Thư viện</a>
                </div>

                <div class="sidebar-card p-3 mt-4 text-center">
                    <img src="img/fillblank.png" alt="Khuyến mãi" class="img-fluid rounded shadow-sm" style="max-width:100%; height:auto;">
                </div>
            </aside>

            <section class="col-lg-9">
                <div id="dynamic-workspace"></div>
            </section>
        </div>
    </main>

    <footer>
        <div class="footer-container">
            <div style="margin-bottom: 10px;">
                <h6 style="font-weight: 700; letter-spacing: 1px; margin-bottom: 15px;">THÔNG TIN LIÊN HỆ</h6>
                <ul style="list-style: none; padding: 0; font-size: 14px; line-height: 1.8; opacity: 0.8;">
                    <li><i class="bi bi-geo-alt-fill me-2 text-warning"></i> Phòng 121 Nhà 15 tầng, Trường Đại học Quy Nhơn</li>
                    <li><i class="bi bi-envelope-fill me-2 text-warning"></i> shl@qnu.edu.vn</li>
                    <li><i class="bi bi-telephone-fill me-2 text-warning"></i> (84-256) 3846156</li>
                </ul>
            </div>
        </div>
        <div style="background: #000; text-align: center; padding: 15px 0; font-size: 12px; color: #666; margin-top: 30px;">
            Copyright © 2026 TRUNG TÂM SỐ VÀ HỌC LIỆU - ĐH QUY NHƠN
        </div>
    </footer>

    <div class="modal fade" id="loginModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content p-4">
                <h5 class="fw-bold text-primary mb-3 text-center">ĐĂNG NHẬP</h5>
                <form method="POST" action="index.php">
                    <input type="hidden" name="login_action" value="1">
                    <input type="text" name="username" class="form-control mb-3 rounded-pill" placeholder="Mã SV / Admin" required>
                    <input type="password" name="password" class="form-control mb-3 rounded-pill" placeholder="Mật khẩu" required>
                    <button type="submit" class="btn btn-primary w-100 rounded-pill fw-bold">XÁC NHẬN</button>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script type="text/javascript">
        // 1. CHUẨN BỊ DỮ LIỆU
        const rawData = <?php echo $books_json; ?>;
        const QNU_DATABASE = rawData.map(book => ({
            id: book.id,
            category: book.category || 'Khác',
            title: book.title,
            author: book.author,
            quantity: parseInt(book.quantity || 0),
            ebook_available: parseInt(book.ebook_available || 0),
            ebook_url: book.ebook_url || '',
            img: book.image_url && book.image_url.trim() !== ''
                ? book.image_url
                : 'img/default.png'
        }));

        // 2. BIẾN PHÂN TRANG (PAGINATION)
        const itemsPerPage = 16; // Số sách mỗi trang
        let currentPage = 1;
        let currentFilteredData = []; // Danh sách đang được hiển thị (đã lọc)

        // 3. KHỞI TẠO KHUNG LÀM VIỆC CÓ CHỨA KHU VỰC PHÂN TRANG
        function initWorkspace(title) {
            document.getElementById('dynamic-workspace').innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4 class="fw-bold m-0 text-primary">${title}</h4>
                    <span class="badge bg-primary rounded-pill px-3 py-2" id="item-count">0 tài liệu</span>
                </div>
                <div class="row row-cols-2 row-cols-md-3 row-cols-xl-4 g-4" id="render-target"></div>
                <div id="pagination-container" class="mt-5"></div>
            `;
        }

        // 4. LỌC THEO THỂ LOẠI
        function loadContent(type, btn) {
            document.querySelectorAll('.list-group-item').forEach(el => el.classList.remove('active'));
            btn.classList.add('active');

            let title = 'TẤT CẢ TÀI LIỆU';
            if (type === 'physical') title = 'TÀI LIỆU VẬT LÍ';
            else if (type === 'ebook') title = 'TÀI LIỆU ĐIỆN TỬ';
            initWorkspace(title);
            
            // Lọc dữ liệu và reset về trang 1
            if (type === 'all') {
                currentFilteredData = QNU_DATABASE;
            } else if (type === 'physical') {
                currentFilteredData = QNU_DATABASE.filter(x => x.quantity > 0);
            } else if (type === 'ebook') {
                currentFilteredData = QNU_DATABASE.filter(x => x.ebook_available === 1 && x.ebook_url.trim() !== '');
            } else {
                currentFilteredData = QNU_DATABASE;
            }

            currentPage = 1;
            renderLibrary();
        }

        // 5. TÌM KIẾM SÁCH
        function executeGlobalSearch() {
            const kw = document.getElementById('master-search-input').value.toLowerCase();
            document.querySelectorAll('.list-group-item').forEach(el => el.classList.remove('active'));
            initWorkspace("KẾT QUẢ TÌM KIẾM: '" + kw + "'");
            
            // Lọc dữ liệu và reset về trang 1
            currentFilteredData = QNU_DATABASE.filter(b => 
                b.title.toLowerCase().includes(kw) || 
                b.author.toLowerCase().includes(kw) || 
                b.category.toLowerCase().includes(kw)
            );
            currentPage = 1;
            renderLibrary();
        }

        // 6. RENDER SÁCH (CHỈ RENDER THEO SỐ TRANG HIỆN TẠI)
        function renderLibrary() {
            const target = document.getElementById('render-target');
            document.getElementById('item-count').innerText = currentFilteredData.length + " tài liệu";
            
            if (currentFilteredData.length === 0) {
                target.innerHTML = `<div class="col-12 text-center text-muted mt-5"><i class="bi bi-inbox fs-1"></i><p>Không tìm thấy tài liệu phù hợp.</p></div>`;
                document.getElementById('pagination-container').innerHTML = '';
                return;
            }

            // Tính toán khoảng cắt dữ liệu (Slice)
            const startIndex = (currentPage - 1) * itemsPerPage;
            const endIndex = startIndex + itemsPerPage;
            const pageData = currentFilteredData.slice(startIndex, endIndex);

            // Vẽ sách ra màn hình
            target.innerHTML = pageData.map(i => {
                let statusHtml = i.quantity > 0
                    ? `<span class="badge bg-success">Còn ${i.quantity}</span>`
                    : (i.ebook_available == 1
                        ? `<span class="badge bg-info text-white">Chỉ có bản điện tử</span>`
                        : `<span class="badge bg-danger">Đã hết</span>`);

                let borrowBtn = i.quantity > 0
                    ? `<a href="borrow.php?id=${i.id}" 
                          onclick="event.stopPropagation();" 
                          class="btn btn-sm btn-primary w-100 rounded-pill mt-auto">
                          Mượn sách vật lí
                       </a>` 
                    : (i.ebook_available == 1 && i.ebook_url && i.ebook_url.trim() !== '' ? '' : `<button 
                          class="btn btn-sm btn-secondary w-100 rounded-pill mt-auto" 
                          onclick="event.stopPropagation();" 
                          disabled>
                          Hết sách vật lí
                       </button>`);

                let ebookBtn = (i.ebook_available == 1 && i.ebook_url && i.ebook_url.trim() !== '')
                    ? `<a href="${i.ebook_url}" 
                          target="_blank"
                          onclick="event.stopPropagation();" 
                          class="btn btn-sm btn-success w-100 rounded-pill mt-2">
                          Đọc ebook
                       </a>`
                    : '';

                return `
                    <div class="col info-content-fade d-flex">
                        <div class="book-card shadow-sm w-100 p-2" 
                             onclick="window.location.href='detail.php?id=${i.id}'" 
                             style="cursor:pointer;">
                             
                            <div class="book-img-box rounded">
                                <img 
                                    src="${i.img || 'img/default.png'}"
                                    alt="${i.title}"
                                    onerror="this.onerror=null;this.src='img/default.png';"
                                    class="rounded">
                            </div>

                            <div class="p-2 d-flex flex-column flex-grow-1">
                                <div class="fw-bold small mb-1 book-title" 
                                     style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; height: 38px;" 
                                     title="${i.title}">
                                    ${i.title}
                                </div>

                                <div class="text-muted mb-2 author-line" style="font-size: 12px;">
                                    Tác giả: <span class="author-text">${i.author}</span>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    ${statusHtml}
                                    <span class="badge bg-light text-dark border" style="font-size: 10px;">
                                        ${i.category}
                                    </span>
                                </div>

                                <div class="d-grid gap-2" style="margin-top:auto;">
                                    ${borrowBtn}
                                    ${ebookBtn}
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');

            // Cập nhật thanh phân trang
            renderPagination();
        }

        // 7. VẼ THANH CHUYỂN TRANG BÊN DƯỚI
        function renderPagination() {
            const totalPages = Math.ceil(currentFilteredData.length / itemsPerPage);
            const pagContainer = document.getElementById('pagination-container');
            
            if (totalPages <= 1) {
                pagContainer.innerHTML = ''; return;
            }

            let html = `<nav><ul class="pagination justify-content-center mb-0">`;
            
            // Nút "Trước"
            html += `<li class="page-item ${currentPage === 1 ? 'disabled' : ''}"><a class="page-link shadow-sm" href="javascript:void(0)" onclick="changePage(${currentPage - 1})"><i class="bi bi-chevron-left"></i> Trước</a></li>`;
            
            // Logic Dải số thông minh (1 2 3 ... N)
            const range = 2;
            for (let i = 1; i <= totalPages; i++) {
                if (i === 1 || i === totalPages || (i >= currentPage - range && i <= currentPage + range)) {
                    html += `<li class="page-item ${currentPage === i ? 'active' : ''}"><a class="page-link shadow-sm" href="javascript:void(0)" onclick="changePage(${i})">${i}</a></li>`;
                } else if (i === currentPage - range - 1 || i === currentPage + range + 1) {
                    html += `<li class="page-item disabled"><a class="page-link shadow-sm" href="javascript:void(0)">...</a></li>`;
                }
            }
            
            // Nút "Sau"
            html += `<li class="page-item ${currentPage === totalPages ? 'disabled' : ''}"><a class="page-link shadow-sm" href="javascript:void(0)" onclick="changePage(${currentPage + 1})">Sau <i class="bi bi-chevron-right"></i></a></li>`;
            
            html += `</ul></nav>`;
            pagContainer.innerHTML = html;
        }

        // 8. HÀM CHUYỂN TRANG
        function changePage(page) {
            currentPage = page;
            renderLibrary();
            // Cuộn mượt mà lên đầu khu vực kết quả
            document.getElementById('search-section').scrollIntoView({ behavior: 'smooth' });
        }

        // Nội quy tĩnh
        function showStaticInfo(type, btn) {
            document.querySelectorAll('.list-group-item').forEach(el => el.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById('dynamic-workspace').innerHTML = `
                <div class="info-content-fade">
                    <h4 class="fw-bold text-primary mb-4">NỘI QUY MƯỢN TRẢ</h4>
                    <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius:15px;">
                        <div class="row">
                            <div class="col-md-6 border-end">
                                <h6 class="text-danger fw-bold"><i class="bi bi-book-half"></i> Mượn tại chỗ</h6>
                                <p class="small text-muted">Xuất trình thẻ Sinh viên khi mượn. Tối đa 3 cuốn mỗi lần.</p>
                            </div>
                            <div class="col-md-6 ps-md-4">
                                <h6 class="text-success fw-bold"><i class="bi bi-house-door"></i> Mượn về nhà</h6>
                                <p class="small text-muted">Hỗ trợ cho giáo trình học tập. Phạt quá hạn 2.000 VNĐ/ngày.</p>
                            </div>
                        </div>
                    </div>
                </div>`;
        }

        window.onload = () => {
            loadContent('all', document.querySelector('.list-group-item'));
            <?php if($login_error != ''): ?>
                var myModal = new bootstrap.Modal(document.getElementById('loginModal'));
                myModal.show();
            <?php endif; ?>
        };
    </script>
</body>
</html>
