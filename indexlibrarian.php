<?php
session_start();
require_once 'config.php';
require_once 'logger.php';
require_once 'notification_helper.php';
function getBookChangesLog($oldBook, $newBook) {
    $fields = [
        'title' => 'Tên sách',
        'author' => 'Tác giả',
        'category' => 'Thể loại',
        'publish_year' => 'Năm xuất bản',
        'pages' => 'Số trang',
        'language' => 'Ngôn ngữ',
        'description' => 'Nội dung chính',
        'quantity' => 'Số lượng',
        'ebook_available' => 'Ebook',
        'ebook_url' => 'Link ebook',
        'image_url' => 'Ảnh bìa'
    ];

    $changes = [];

    foreach ($fields as $key => $label) {
        $oldValue = $oldBook[$key] ?? '';
        $newValue = $newBook[$key] ?? '';

        if ($key === 'ebook_available') {
            $oldValue = ((int)$oldValue === 1) ? 'Có' : 'Không';
            $newValue = ((int)$newValue === 1) ? 'Có' : 'Không';
        }

        $oldValue = trim((string)$oldValue);
        $newValue = trim((string)$newValue);

        if ($oldValue !== $newValue) {
            if ($oldValue === '') $oldValue = '(trống)';
            if ($newValue === '') $newValue = '(trống)';

            // Nội dung chính có thể rất dài, cắt ngắn cho log dễ đọc
            if ($key === 'description') {
                $oldValue = mb_substr($oldValue, 0, 120);
                $newValue = mb_substr($newValue, 0, 120);
            }

            $changes[] = "- {$label}: \"{$oldValue}\" → \"{$newValue}\"";
        }
    }

    return $changes;
}
function uploadBookImage($inputName, $oldImage = null) {
    if (!isset($_FILES[$inputName]) || $_FILES[$inputName]['error'] !== UPLOAD_ERR_OK) {
        return $oldImage;
    }

    $uploadDir = 'images/books/';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $fileTmp = $_FILES[$inputName]['tmp_name'];

    if (getimagesize($fileTmp) === false) {
        return $oldImage;
    }

    $fileName = $_FILES[$inputName]['name'];
    $fileSize = $_FILES[$inputName]['size'];

    $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if (!in_array($ext, $allowedExt)) {
        return $oldImage;
    }

    if ($fileSize > 5 * 1024 * 1024) {
        return $oldImage;
    }

    $newFileName = 'book_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
    $targetPath = $uploadDir . $newFileName;

    if (move_uploaded_file($fileTmp, $targetPath)) {
        return $targetPath;
    }

    return $oldImage;
}

if (!isset($_SESSION['username']) || ($_SESSION['role'] !== 'librarian' && $_SESSION['role'] !== 'admin')) {
    header("Location: index.php"); exit;
}

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'books';

// --- CẬP NHẬT THÔNG TIN CÁ NHÂN THỦ THƯ ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    $fullname = trim($_POST['fullname']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    
    // Lưu vào full_name thay vì major_name
    $stmt = $pdo->prepare("UPDATE Users SET full_name = ?, email = ?, phone_number = ? WHERE username = ?");
    $stmt->execute([$fullname, $email, $phone, $_SESSION['username']]);
    $_GET['profile_msg'] = 'updated';
}

// --- TRUY XUẤT THÔNG TIN THỦ THƯ ---
$stmt = $pdo->prepare("SELECT * FROM Users WHERE username = ?");
$stmt->execute([$_SESSION['username']]);
$librarian_info = $stmt->fetch();
if ($librarian_info) {
    $librarian_info['phone_number'] = $librarian_info['phone_number'] ?? $librarian_info['phone'] ?? '';
}

// --- ĐỔI MẬT KHẨU CHO THỦ THƯ ---
$change_msg = '';
if ($tab === 'account' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['old_password'], $_POST['new_password'], $_POST['confirm_password'])) {
    $old = $_POST['old_password'];
    $new = $_POST['new_password'];
    $confirm = $_POST['confirm_password'];
    $stmt = $pdo->prepare("SELECT password FROM Users WHERE username = ?");
    $stmt->execute([$_SESSION['username']]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($old, $user['password'])) {
        $change_msg = "<div class='alert alert-danger'><i class='bi bi-exclamation-triangle'></i> Mật khẩu cũ không đúng!</div>";
    } elseif ($new !== $confirm) {
        $change_msg = "<div class='alert alert-danger'><i class='bi bi-exclamation-triangle'></i> Mật khẩu mới không khớp!</div>";
    } elseif (strlen($new) < 4) {
        $change_msg = "<div class='alert alert-danger'><i class='bi bi-exclamation-triangle'></i> Mật khẩu mới phải từ 4 ký tự.</div>";
    } else {
        $hashedNewPass = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE Users SET password = ? WHERE username = ?");
        $stmt->execute([$hashedNewPass, $_SESSION['username']]);
        $change_msg = "<div class='alert alert-success'><i class='bi bi-check-circle'></i> Đổi mật khẩu thành công!</div>";
    }
}

// --- NGHIỆP VỤ 1: QUẢN LÝ SÁCH (THÊM, SỬA, XÓA) ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['book_action'])) {

    // =========================
    // THÊM SÁCH
    // =========================
    if ($_POST['book_action'] == 'add') {
        $title = trim($_POST['title']); 
        $author = trim($_POST['author']); 
        $cat = trim($_POST['category']); 
        $qty = (int)$_POST['quantity'];

        $ebook_available = isset($_POST['ebook_available']) ? (int)$_POST['ebook_available'] : 0;
        $ebook_url = trim($_POST['ebook_url'] ?? '');

        $publish_year = !empty($_POST['publish_year']) ? (int)$_POST['publish_year'] : null;
        $pages = !empty($_POST['pages']) ? (int)$_POST['pages'] : null;
        $language = trim($_POST['language'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $image_url = uploadBookImage('cover_image');

        $stmt = $pdo->prepare("
            INSERT INTO Books 
            (
                title, author, category, publish_year, pages, language, description,
                quantity, ebook_available, ebook_url, image_url
            ) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $title,
            $author,
            $cat,
            $publish_year,
            $pages,
            $language,
            $description,
            $qty,
            $ebook_available,
            $ebook_url,
            $image_url
        ]);

        $book_id = $pdo->lastInsertId();

        writeBookLog(
            "THỦ THƯ {$_SESSION['username']} thêm sách BOOK_ID {$book_id} - \"{$title}\", tác giả \"{$author}\", thể loại \"{$cat}\", số lượng {$qty}, ebook " . ($ebook_available ? "Có" : "Không")
        );
    } 

    // =========================
    // SỬA SÁCH
    // =========================
    elseif ($_POST['book_action'] == 'edit') {
    $b_id = (int)$_POST['book_id'];

    $title = trim($_POST['title']); 
    $author = trim($_POST['author']); 
    $cat = trim($_POST['category']); 
    $qty = (int)$_POST['quantity'];

    $ebook_available = isset($_POST['ebook_available']) ? (int)$_POST['ebook_available'] : 0;
    $ebook_url = trim($_POST['ebook_url'] ?? '');

    $publish_year = !empty($_POST['publish_year']) ? (int)$_POST['publish_year'] : null;
    $pages = !empty($_POST['pages']) ? (int)$_POST['pages'] : null;
    $language = trim($_POST['language'] ?? '');
    $description = trim($_POST['description'] ?? '');

    // Lấy toàn bộ thông tin cũ trước khi sửa
    $stmt = $pdo->prepare("
        SELECT 
            title, author, category, publish_year, pages, language, description,
            quantity, ebook_available, ebook_url, image_url
        FROM Books 
        WHERE id = ?
    ");
    $stmt->execute([$b_id]);
    $oldBook = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$oldBook) {
        writeBookLog(
    "THỦ THƯ {$_SESSION['username']} thêm sách mới BOOK_ID {$book_id}\n" .
    "- Tên sách: \"{$title}\"\n" .
    "- Tác giả: \"{$author}\"\n" .
    "- Thể loại: \"{$cat}\"\n" .
    "- Năm xuất bản: \"" . ($publish_year ?? 'trống') . "\"\n" .
    "- Số trang: \"" . ($pages ?? 'trống') . "\"\n" .
    "- Ngôn ngữ: \"" . ($language ?: 'trống') . "\"\n" .
    "- Số lượng: \"{$qty}\"\n" .
    "- Ebook: \"" . ($ebook_available ? 'Có' : 'Không') . "\"\n" .
    "- Link ebook: \"" . ($ebook_url ?: 'trống') . "\"\n" .
    "- Ảnh bìa: \"" . ($image_url ?: 'trống') . "\""
);

        header("Location: indexlibrarian.php?tab=books");
        exit;
    }

    // Nếu không upload ảnh mới thì giữ ảnh cũ
    $oldImage = $oldBook['image_url'] ?? null;
    $image_url = uploadBookImage('cover_image', $oldImage);

    // Dữ liệu mới để so sánh log
    $newBook = [
        'title' => $title,
        'author' => $author,
        'category' => $cat,
        'publish_year' => $publish_year,
        'pages' => $pages,
        'language' => $language,
        'description' => $description,
        'quantity' => $qty,
        'ebook_available' => $ebook_available,
        'ebook_url' => $ebook_url,
        'image_url' => $image_url
    ];

    $stmt = $pdo->prepare("
        UPDATE Books 
        SET 
            title = ?, 
            author = ?, 
            category = ?, 
            publish_year = ?, 
            pages = ?, 
            language = ?, 
            description = ?, 
            quantity = ?, 
            ebook_available = ?, 
            ebook_url = ?, 
            image_url = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $title,
        $author,
        $cat,
        $publish_year,
        $pages,
        $language,
        $description,
        $qty,
        $ebook_available,
        $ebook_url,
        $image_url,
        $b_id
    ]);

    // So sánh dữ liệu cũ và mới
    $changes = getBookChangesLog($oldBook, $newBook);

    if (!empty($changes)) {
        writeBookLog(
            "THỦ THƯ {$_SESSION['username']} sửa BOOK_ID {$b_id} - \"{$oldBook['title']}\"\n" .
            implode("\n", $changes)
        );
    } else {
        writeBookLog(
            "THỦ THƯ {$_SESSION['username']} mở sửa BOOK_ID {$b_id} - \"{$oldBook['title']}\" nhưng không thay đổi dữ liệu"
        );
    }
}

    // =========================
    // XÓA SÁCH
    // =========================
    elseif ($_POST['book_action'] == 'delete') {
        $b_id = (int)$_POST['book_id'];

        // Lấy thông tin sách trước khi xóa để ghi log
        $stmt = $pdo->prepare("
    SELECT 
        title, author, category, publish_year, pages, language, description,
        quantity, ebook_available, ebook_url, image_url
    FROM Books 
    WHERE id = ?
");
        $stmt->execute([$b_id]);
        $bookDeleted = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("DELETE FROM Books WHERE id = ?");
        $stmt->execute([$b_id]);

        if ($bookDeleted) {
    writeBookLog(
        "THỦ THƯ {$_SESSION['username']} xóa sách BOOK_ID {$b_id}\n" .
        "- Tên sách: \"{$bookDeleted['title']}\"\n" .
        "- Tác giả: \"{$bookDeleted['author']}\"\n" .
        "- Thể loại: \"{$bookDeleted['category']}\"\n" .
        "- Năm xuất bản: \"" . ($bookDeleted['publish_year'] ?: 'trống') . "\"\n" .
        "- Số trang: \"" . ($bookDeleted['pages'] ?: 'trống') . "\"\n" .
        "- Ngôn ngữ: \"" . ($bookDeleted['language'] ?: 'trống') . "\"\n" .
        "- Số lượng trước khi xóa: \"{$bookDeleted['quantity']}\"\n" .
        "- Ebook: \"" . ((int)$bookDeleted['ebook_available'] === 1 ? 'Có' : 'Không') . "\"\n" .
        "- Link ebook: \"" . ($bookDeleted['ebook_url'] ?: 'trống') . "\"\n" .
        "- Ảnh bìa: \"" . ($bookDeleted['image_url'] ?: 'trống') . "\""
    );
}
        } else {
            writeBookLog(
                "THỦ THƯ {$_SESSION['username']} cố gắng xóa BOOK_ID {$b_id} nhưng không tìm thấy sách"
            );
        }
    

    header("Location: indexlibrarian.php?tab=books");
    exit;
}

// --- NGHIỆP VỤ 2: DUYỆT / TỪ CHỐI / TRẢ SÁCH ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['req_action'])) {
    $req_id = (int)($_POST['req_id'] ?? 0);
    $action = $_POST['req_action'] ?? '';

    // Lấy đầy đủ thông tin yêu cầu + sinh viên + sách
    $stmt = $pdo->prepare("
        SELECT 
            br.*,
            u.username,
            COALESCE(u.full_name, u.major_name, '') AS full_name,
            u.email,
            u.phone_number,
            b.title AS book_title
        FROM BorrowRequests br
        JOIN Users u ON br.user_id = u.id
        JOIN Books b ON br.book_id = b.id
        WHERE br.id = ?
    ");
    $stmt->execute([$req_id]);
    $req = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$req) {
        header("Location: indexlibrarian.php?tab=requests");
        exit;
    }

    $studentName = trim($req['full_name'] ?? '');
    if ($studentName === '') {
        $studentName = 'Chưa cập nhật tên';
    }

    // =========================
    // DUYỆT YÊU CẦU MƯỢN
    // =========================
    if ($action === 'approve' && $req['status'] === 'pending') {
        $stmt = $pdo->prepare("SELECT quantity FROM Books WHERE id = ?");
        $stmt->execute([$req['book_id']]);
        $bookQty = (int)$stmt->fetchColumn();

        if ($bookQty >= (int)$req['quantity']) {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("UPDATE BorrowRequests SET status = 'approved' WHERE id = ?");
                $stmt->execute([$req_id]);

                $stmt = $pdo->prepare("UPDATE Books SET quantity = quantity - ? WHERE id = ?");
                $stmt->execute([$req['quantity'], $req['book_id']]);

                $pdo->commit();

                createNotification(
                    $pdo,
                    $req['user_id'],
                    'Yêu cầu mượn sách đã được duyệt',
                    'Yêu cầu mượn sách "' . $req['book_title'] . '" của bạn đã được duyệt. Vui lòng đến thư viện để nhận sách.',
                    'success'
                );

                writeBorrowLog(
                    "THỦ THƯ {$_SESSION['username']} duyệt cho USER_ID {$req['user_id']} - {$req['username']} ({$studentName}) mượn BOOK_ID {$req['book_id']} - \"{$req['book_title']}\", REQUEST_ID {$req_id}, số lượng {$req['quantity']}"
                );
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                writeBorrowLog(
                    "LỖI: THỦ THƯ {$_SESSION['username']} duyệt REQUEST_ID {$req_id} thất bại. Lỗi: " . $e->getMessage()
                );
            }
        } else {
            createNotification(
                $pdo,
                $req['user_id'],
                'Yêu cầu mượn sách chưa được duyệt',
                'Yêu cầu mượn sách "' . $req['book_title'] . '" chưa được duyệt vì số lượng sách trong kho không đủ. Hiện còn ' . $bookQty . ' cuốn.',
                'warning'
            );

            writeBorrowLog(
                "THỦ THƯ {$_SESSION['username']} không thể duyệt REQUEST_ID {$req_id} của USER_ID {$req['user_id']} - {$req['username']} ({$studentName}) vì không đủ sách. BOOK_ID {$req['book_id']} - \"{$req['book_title']}\", yêu cầu {$req['quantity']}, còn {$bookQty}"
            );
        }
    }

    // =========================
    // TỪ CHỐI YÊU CẦU MƯỢN
    // =========================
    elseif ($action === 'reject' && $req['status'] === 'pending') {
        $reason = trim($_POST['reject_reason'] ?? '');

        if ($reason === '') {
            $reason = 'Không có lý do cụ thể';
        }

        try {
            createNotification(
                $pdo,
                $req['user_id'],
                'Yêu cầu mượn sách bị từ chối',
                'Yêu cầu mượn sách "' . $req['book_title'] . '" của bạn đã bị từ chối. Lý do: ' . $reason,
                'danger'
            );

            writeBorrowLog(
                "THỦ THƯ {$_SESSION['username']} từ chối yêu cầu REQUEST_ID {$req_id} của USER_ID {$req['user_id']} - {$req['username']} ({$studentName}), BOOK_ID {$req['book_id']} - \"{$req['book_title']}\", lý do: {$reason}"
            );

            // Vì hệ thống chỉ giữ pending/approved nên từ chối xong sẽ xóa khỏi BorrowRequests
            $stmt = $pdo->prepare("DELETE FROM BorrowRequests WHERE id = ?");
            $stmt->execute([$req_id]);
        } catch (Exception $e) {
            writeBorrowLog(
                "LỖI: THỦ THƯ {$_SESSION['username']} từ chối REQUEST_ID {$req_id} thất bại. Lỗi: " . $e->getMessage()
            );
        }
    }

    // =========================
    // XÁC NHẬN TRẢ SÁCH
    // =========================
    elseif ($action === 'return' && $req['status'] === 'approved') {
        $today = date('Y-m-d');
        $late_fee = 0;

        $diff_days = (strtotime($today) - strtotime($req['return_date'])) / 86400;

        if ($diff_days > 0) {
            $late_fee = $diff_days * 10000;
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("UPDATE Books SET quantity = quantity + ? WHERE id = ?");
            $stmt->execute([$req['quantity'], $req['book_id']]);

            $stmt = $pdo->prepare("DELETE FROM BorrowRequests WHERE id = ?");
            $stmt->execute([$req_id]);

            $pdo->commit();

            createNotification(
                $pdo,
                $req['user_id'],
                'Xác nhận trả sách thành công',
                'Bạn đã trả sách "' . $req['book_title'] . '" thành công. Phí trễ hạn: ' . number_format($late_fee, 0, ',', '.') . 'đ.',
                $late_fee > 0 ? 'warning' : 'success'
            );

            writeBorrowLog(
                "THỦ THƯ {$_SESSION['username']} xác nhận USER_ID {$req['user_id']} - {$req['username']} ({$studentName}) đã trả BOOK_ID {$req['book_id']} - \"{$req['book_title']}\", REQUEST_ID {$req_id}, số lượng {$req['quantity']}, ngày trả thực tế {$today}, phí trễ hạn {$late_fee}đ. Đã xóa khỏi BorrowRequests"
            );
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            writeBorrowLog(
                "LỖI: THỦ THƯ {$_SESSION['username']} xác nhận trả REQUEST_ID {$req_id} thất bại. Lỗi: " . $e->getMessage()
            );
        }
    }

    header("Location: indexlibrarian.php?tab=requests");
    exit;
}
// --- XỬ LÝ LẤY SÁCH ĐỂ SỬA ---
$edit_book = null;
if (isset($_GET['edit_book'])) {
    $stmt = $pdo->prepare("SELECT * FROM Books WHERE id = ?");
    $stmt->execute([$_GET['edit_book']]);
    $edit_book = $stmt->fetch();
}

// ==========================================
// LOGIC PHÂN TRANG & TÌM KIẾM SÁCH
// ==========================================
$limit = 32; // 32 cuốn sách mỗi trang
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$search_sql = "";
$params = [];

if ($search !== '') {
    $search_sql = "WHERE title LIKE ? OR author LIKE ? OR category LIKE ?";
    $params = ["%$search%", "%$search%", "%$search%"];
}

// Đếm tổng số sách để tính số trang
$stmt_total = $pdo->prepare("SELECT COUNT(*) FROM Books $search_sql");
$stmt_total->execute($params);
$total_books = $stmt_total->fetchColumn();
$total_pages = ceil($total_books / $limit);

// Lấy danh sách sách có phân trang
$stmt_books = $pdo->prepare("SELECT * FROM Books $search_sql ORDER BY id DESC LIMIT $limit OFFSET $offset");
$stmt_books->execute($params);
$books = $stmt_books->fetchAll();

// Lấy danh sách yêu cầu mượn kèm thông tin liên hệ của sinh viên
// Danh sách chờ duyệt
$pending_reqs = $pdo->query("
    SELECT 
        br.*, 
        b.title, 
        u.id AS student_id,
        u.username,
        u.full_name,
        u.phone_number AS phone,
        u.email
    FROM BorrowRequests br
    JOIN Books b ON br.book_id = b.id
    JOIN Users u ON br.user_id = u.id
    WHERE br.status = 'pending'
    ORDER BY br.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Danh sách đang mượn
$approved_reqs = $pdo->query("
    SELECT 
        br.*, 
        b.title, 
        u.id AS student_id,
        u.username,
        u.full_name,
        u.phone_number AS phone,
        u.email
    FROM BorrowRequests br
    JOIN Books b ON br.book_id = b.id
    JOIN Users u ON br.user_id = u.id
    WHERE br.status = 'approved'
    ORDER BY br.return_date ASC, br.id DESC
")->fetchAll(PDO::FETCH_ASSOC);
$pending_count = count($pending_reqs);
$approved_count = count($approved_reqs);
?>

<!DOCTYPE html>
<html lang="vi" dir="ltr">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
    <title>Quản lý Thư viện | Thủ thư QNU</title>
    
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

        /* HEADER */
        .qnu-header { background: white; border-top: 5px solid var(--qnu-blue); padding: 15px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .university-name { color: var(--qnu-blue); font-weight: 900; font-size: 1.4rem; text-transform: uppercase; }
        .library-name { color: #ce1126; font-weight: 600; font-size: 1.1rem; }
        
        /* SIDEBAR & CONTENT */
        .content-card { background: white; border-radius: 12px; box-shadow: var(--shadow); border: none; padding: 25px; margin-bottom: 25px;}
        .nav-pills .nav-link { color: #555; font-weight: 500; border-radius: 8px; padding: 12px 20px; margin-bottom: 10px; transition: 0.3s; }
        .nav-pills .nav-link:hover { background: #f8f9fa; }
        .nav-pills .nav-link.active { background-color: var(--qnu-blue); color: white; }
        
        .table-hover tbody tr:hover { background-color: #f8f9fa; }
        .table th { background-color: #f8f9fa; color: #333; font-weight: 600; }
        
        .pagination .page-link { color: var(--qnu-blue); }
        .pagination .page-item.active .page-link { background-color: var(--qnu-blue); border-color: var(--qnu-blue); }
        
        footer { background: #0f172a; color: #fff; padding: 30px 0 0 0; border-top: 4px solid var(--qnu-gold); margin-top: auto; }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">

    <header class="qnu-header sticky-top">
        <div class="container-fluid px-4 d-flex justify-content-between align-items-center">
            <div style="display: flex; align-items: center;">
                <img src="images/qnu_logo.png" alt="Logo thư viện" style="height: 65px;">
                <div class="ms-3 d-none d-md-block">
                    <h1 class="university-name m-0 fs-5">HỆ THỐNG QUẢN LÝ THƯ VIỆN</h1>
                    <div class="library-name fs-6">DÀNH CHO THỦ THƯ</div>
                </div>
            </div>
            
            <div class="d-flex align-items-center">
                <span class="me-3 fw-bold text-primary small"><i class="bi bi-person-badge-fill fs-5 align-middle me-1"></i> <?php echo $_SESSION['username']; ?></span>
                <a href="logout.php" class="btn btn-danger btn-sm rounded-pill px-3"><i class="bi bi-box-arrow-right"></i> Đăng xuất</a>
            </div>
        </div>
    </header>

    <main class="container-fluid px-4 py-4 flex-grow-1">
        <div class="row">
            <div class="col-lg-2 mb-4">
                <div class="content-card p-3 sticky-top" style="top: 100px;">
                    <div class="nav flex-column nav-pills">
                        <a href="?tab=books" class="nav-link <?php echo $tab=='books'?'active':''; ?>">
                            <i class="bi bi-journal-album me-2"></i> Quản lý sách
                        </a>
                        <a href="?tab=requests" class="nav-link <?php echo $tab=='requests'?'active':''; ?> d-flex justify-content-between align-items-center">
    <span>
        <i class="bi bi-journal-check me-2"></i> Duyệt Mượn / Trả
    </span>

    <?php if($pending_count > 0): ?>
        <span class="badge rounded-pill bg-danger">
            <?php echo $pending_count; ?>
        </span>
    <?php endif; ?>
</a>
                        <hr class="text-muted opacity-25">
                        <a href="?tab=profile" class="nav-link <?php echo $tab=='profile'?'active':''; ?>">
                            <i class="bi bi-person-circle me-2"></i> Tài khoản cá nhân
                        </a>
                        <a href="?tab=account" class="nav-link <?php echo $tab=='account'?'active':''; ?>">
                            <i class="bi bi-shield-lock me-2"></i> Đổi mật khẩu
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-lg-10">
                
                <?php if($tab == 'profile'): ?>
                <div class="content-card mx-auto" style="max-width: 650px;">
                    <h4 class="fw-bold text-primary mb-4 text-center"><i class="bi bi-person-vcard"></i> Thông Tin Cá Nhân Thủ Thư</h4>
                    
                    <?php if(isset($_GET['profile_msg']) && $_GET['profile_msg'] === 'updated'): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="bi bi-check-circle-fill me-2"></i> Cập nhật thông tin thành công!
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="?tab=profile">
                        <input type="hidden" name="update_profile" value="1">
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Tên đăng nhập</label>
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($librarian_info['username']); ?>" disabled>
                            <small class="text-muted">Không thể thay đổi</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Họ và tên</label>
                            <input type="text" name="fullname" class="form-control" value="<?php echo htmlspecialchars($librarian_info['full_name'] ?? ''); ?>" placeholder="Nhập họ tên" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Email</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($librarian_info['email'] ?? ''); ?>" placeholder="Nhập email" required>
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label fw-bold small text-muted">Số điện thoại</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-telephone"></i></span>
                                <input type="tel" name="phone" class="form-control" value="<?php echo htmlspecialchars($librarian_info['phone_number'] ?? ''); ?>" placeholder="Nhập số điện thoại">
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary w-100 fw-bold py-2"><i class="bi bi-check-circle me-2"></i> LƯU THAY ĐỔI</button>
                    </form>
                </div>
                <?php endif; ?>
                <?php if($tab == 'account'): ?>
                <div class="content-card mx-auto" style="max-width: 600px;">
                    <h4 class="fw-bold text-primary mb-4 text-center"><i class="bi bi-key-fill"></i> Đổi Mật Khẩu Thủ Thư</h4>
                    <?php echo $change_msg; ?>
                    <form method="POST" action="?tab=account">
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Mật khẩu cũ</label>
                            <input type="password" name="old_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Mật khẩu mới</label>
                            <input type="password" name="new_password" class="form-control" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-bold small text-muted">Nhập lại mật khẩu mới</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 fw-bold py-2"><i class="bi bi-save"></i> CẬP NHẬT</button>
                    </form>
                </div>
                <?php endif; ?>

                <?php if($tab == 'books'): ?>
                <div class="row">
                    <div class="col-lg-3 mb-4">
                        <div class="content-card">
                            <h5 class="fw-bold text-primary mb-3">
                                <?php echo $edit_book ? '<i class="bi bi-pencil-square text-warning"></i> Sửa Thông Tin' : '<i class="bi bi-plus-circle text-success"></i> Thêm Sách Mới'; ?>
                            </h5>
                            <form method="POST" action="?tab=books" enctype="multipart/form-data">
                                <?php if($edit_book): ?>
                                    <input type="hidden" name="book_action" value="edit">
                                    <input type="hidden" name="book_id" value="<?php echo $edit_book['id']; ?>">
                                <?php else: ?>
                                    <input type="hidden" name="book_action" value="add">
                                <?php endif; ?>
                                
                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Tên sách</label>
                                    <input type="text" name="title" class="form-control form-control-sm" value="<?php echo $edit_book ? htmlspecialchars($edit_book['title']) : ''; ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Tác giả</label>
                                    <input type="text" name="author" class="form-control form-control-sm" value="<?php echo $edit_book ? htmlspecialchars($edit_book['author']) : ''; ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Thể loại</label>
                                    <input type="text" name="category" class="form-control form-control-sm" value="<?php echo $edit_book ? htmlspecialchars($edit_book['category'] ?? '') : ''; ?>" placeholder="Nhập thể loại sách" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-muted mb-1">Số lượng</label>
                                    <input type="number" name="quantity" class="form-control form-control-sm" value="<?php echo $edit_book ? $edit_book['quantity'] : ''; ?>" min="0" required>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Cho mượn sách vật lí?</label>
                                    <select name="physical_available" class="form-select form-select-sm">
                                        <option value="1" <?php echo (!$edit_book || ($edit_book['physical_available'] ?? 1) == 1) ? 'selected' : ''; ?>>Có</option>
                                        <option value="0" <?php echo ($edit_book && ($edit_book['physical_available'] ?? 1) == 0) ? 'selected' : ''; ?>>Không</option>
                                    </select>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Có bản điện tử?</label>
                                    <select name="ebook_available" class="form-select form-select-sm">
                                        <option value="0" <?php echo (!$edit_book || ($edit_book['ebook_available'] ?? 0) == 0) ? 'selected' : ''; ?>>Không</option>
                                        <option value="1" <?php echo ($edit_book && ($edit_book['ebook_available'] ?? 0) == 1) ? 'selected' : ''; ?>>Có</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small text-muted mb-1">Link / file sách điện tử</label>
                                    <input type="text" name="ebook_url" class="form-control form-control-sm"
                                           placeholder="VD: ebooks/lap-trinh-c.pdf"
                                           value="<?php echo $edit_book ? htmlspecialchars($edit_book['ebook_url'] ?? '') : ''; ?>">
                                </div>

                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Năm xuất bản</label>
                                    <input type="number" name="publish_year" class="form-control form-control-sm"
                                           value="<?php echo $edit_book ? htmlspecialchars($edit_book['publish_year'] ?? '') : ''; ?>">
                                </div>

                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Số trang</label>
                                    <input type="number" name="pages" class="form-control form-control-sm"
                                           value="<?php echo $edit_book ? htmlspecialchars($edit_book['pages'] ?? '') : ''; ?>">
                                </div>

                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Ngôn ngữ</label>
                                    <input type="text" name="language" class="form-control form-control-sm"
                                           value="<?php echo $edit_book ? htmlspecialchars($edit_book['language'] ?? 'Tiếng Việt') : 'Tiếng Việt'; ?>">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small text-muted mb-1">Nội dung chính</label>
                                    <textarea name="description" class="form-control form-control-sm" rows="4"><?php echo $edit_book ? htmlspecialchars($edit_book['description'] ?? '') : ''; ?></textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Ảnh bìa sách</label>
                                    <input type="file" name="cover_image" class="form-control" accept="image/*">
                                </div>
                                <?php if ($edit_book && !empty($edit_book['image_url'])): ?>
                                    <div class="mb-3">
                                        <label class="form-label">Ảnh hiện tại</label><br>
                                        <img src="<?php echo htmlspecialchars($edit_book['image_url']); ?>" 
                                             style="width:100px; height:140px; object-fit:cover; border-radius:8px;">
                                    </div>
                                <?php endif; ?>
                                
                                <button type="submit" class="btn <?php echo $edit_book ? 'btn-warning' : 'btn-success'; ?> w-100 btn-sm fw-bold">
                                    <?php echo $edit_book ? 'LƯU THAY ĐỔI' : 'THÊM VÀO KHO'; ?>
                                </button>
                                <?php if($edit_book): ?>
                                    <a href="?tab=books" class="btn btn-secondary w-100 btn-sm mt-2">Hủy</a>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>

                    <div class="col-lg-9">
                        <div class="content-card">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="fw-bold text-dark m-0"><i class="bi bi-bookshelf text-primary"></i> Kho Sách (<?php echo $total_books; ?>)</h5>
                                
                                <form method="GET" class="d-flex" style="width: 350px;">
                                    <input type="hidden" name="tab" value="books">
                                    <div class="input-group input-group-sm">
                                        <input type="text" name="search" class="form-control" placeholder="Tìm tên sách, tác giả..." value="<?php echo htmlspecialchars($search); ?>">
                                        <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
                                        <?php if($search): ?>
                                            <a href="?tab=books" class="btn btn-outline-secondary"><i class="bi bi-x-lg"></i></a>
                                        <?php endif; ?>
                                    </div>
                                </form>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-hover table-bordered align-middle text-sm">
                                    <thead>
                                        <tr class="text-center">
                                            <th width="5%">ID</th>
                                            <th width="10%">Ảnh</th>
                                            <th width="30%">Tên sách</th>
                                            <th width="20%">Tác giả</th>
                                            <th width="15%">Thể loại</th>
                                            <th width="10%">Kho</th>
                                            <th width="10%">Thao tác</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if(count($books) > 0): ?>
                                            <?php foreach($books as $b): ?>
                                            <tr>
                                                <td class="text-center"><?php echo $b['id']; ?></td>
                                                <td class="text-center">
                                                    <?php
                                                        $cover = !empty($b['image_url']) ? $b['image_url'] : 'images/default-book.png';
                                                    ?>
                                                    <img src="<?php echo htmlspecialchars($cover); ?>" style="width:45px; height:65px; object-fit:cover; border-radius:5px;">
                                                </td>
                                                <td class="fw-bold text-primary"><?php echo htmlspecialchars($b['title']); ?></td>
                                                <td><?php echo htmlspecialchars($b['author']); ?></td>
                                                <td class="text-center"><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($b['category']); ?></span></td>
                                                <td class="text-center">
                                                    <?php if($b['quantity'] == 0): ?>
                                                        <span class="badge bg-danger">Hết</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-success"><?php echo $b['quantity']; ?> cuốn</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <a href="?tab=books&edit_book=<?php echo $b['id']; ?>&search=<?php echo urlencode($search); ?>&page=<?php echo $page; ?>" class="btn btn-sm btn-outline-warning" title="Sửa"><i class="bi bi-pencil"></i></a>
                                                    <form method="POST" style="display:inline;">
                                                        <input type="hidden" name="book_id" value="<?php echo $b['id']; ?>">
                                                        <button type="submit" name="book_action" value="delete" class="btn btn-sm btn-outline-danger" onclick="return confirm('Xóa sách này?');" title="Xóa"><i class="bi bi-trash"></i></button>
                                                    </form>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr><td colspan="7" class="text-center py-4 text-muted">Không tìm thấy sách nào.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php if($total_pages > 1): ?>
                            <nav class="mt-3">
                                <ul class="pagination pagination-sm justify-content-center mb-0">
                                    <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?tab=books&search=<?php echo urlencode($search); ?>&page=<?php echo $page-1; ?>">Trước</a>
                                    </li>
                                    
                                    <?php 
                                        $start = max(1, $page - 2);
                                        $end = min($total_pages, $page + 2);
                                        for($i = $start; $i <= $end; $i++): 
                                    ?>
                                        <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                            <a class="page-link" href="?tab=books&search=<?php echo urlencode($search); ?>&page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>

                                    <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?tab=books&search=<?php echo urlencode($search); ?>&page=<?php echo $page+1; ?>">Sau</a>
                                    </li>
                                </ul>
                            </nav>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if($tab == 'requests'): ?>
<div class="content-card">
    <h4 class="fw-bold text-dark mb-4">
        <i class="bi bi-card-checklist text-primary"></i> 
        Quản lý Yêu cầu Mượn & Trả Sách
    </h4>

    <ul class="nav nav-tabs mb-4" id="requestTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button 
                class="nav-link active fw-bold" 
                id="pending-tab" 
                data-bs-toggle="tab" 
                data-bs-target="#pending-pane" 
                type="button" 
                role="tab">
                <i class="bi bi-hourglass-split me-1"></i>
                Chờ duyệt
                <?php if($pending_count > 0): ?>
                    <span class="badge bg-danger ms-1"><?php echo $pending_count; ?></span>
                <?php endif; ?>
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button 
                class="nav-link fw-bold" 
                id="approved-tab" 
                data-bs-toggle="tab" 
                data-bs-target="#approved-pane" 
                type="button" 
                role="tab">
                <i class="bi bi-bookmark-check me-1"></i>
                Đang mượn
                <?php if($approved_count > 0): ?>
                    <span class="badge bg-primary ms-1"><?php echo $approved_count; ?></span>
                <?php endif; ?>
            </button>
        </li>
    </ul>

    <div class="tab-content">

        <!-- TAB 1: CHỜ DUYỆT -->
        <div class="tab-pane fade show active" id="pending-pane" role="tabpanel">
            <?php if(empty($pending_reqs)): ?>
                <div class="alert alert-light border text-center text-muted py-4">
                    <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                    Chưa có yêu cầu chờ duyệt nào.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle">
                        <thead class="table-light text-center">
                            <tr>
                                <th>ID</th>
                                <th>Mã SV</th>
                                <th>Liên hệ</th>
                                <th>Sách</th>
                                <th>SL</th>
                                <th>Ngày mượn</th>
                                <th>Hạn trả</th>
                                <th>Trạng thái</th>
                                <th>Hành động</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach($pending_reqs as $r): ?>
                            <tr>
                                <td class="text-center"><?php echo $r['id']; ?></td>

                                <td class="text-center">
                                    <div class="fw-bold text-primary">
                                        <?php echo htmlspecialchars($r['username']); ?>
                                    </div>
                                    <small class="text-muted">
                                        <?php echo htmlspecialchars($r['full_name'] ?: 'Chưa cập nhật tên'); ?>
                                    </small>
                                </td>

                                <td style="font-size: 13px;">
                                    <div class="d-flex flex-column gap-1">
                                        <?php if(!empty($r['email'])): ?>
                                            <a href="mailto:<?php echo htmlspecialchars($r['email']); ?>" class="text-decoration-none">
                                                <i class="bi bi-envelope-fill text-danger"></i>
                                                <?php echo htmlspecialchars($r['email']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">
                                                <i class="bi bi-envelope-fill"></i> N/A
                                            </span>
                                        <?php endif; ?>

                                        <?php if(!empty($r['phone'])): ?>
                                            <a href="tel:<?php echo htmlspecialchars($r['phone']); ?>" class="text-decoration-none">
                                                <i class="bi bi-telephone-fill text-success"></i>
                                                <?php echo htmlspecialchars($r['phone']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">
                                                <i class="bi bi-telephone-fill"></i> N/A
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td style="max-width:220px;" class="text-truncate" title="<?php echo htmlspecialchars($r['title']); ?>">
                                    <?php echo htmlspecialchars($r['title']); ?>
                                </td>

                                <td class="text-center"><?php echo $r['quantity']; ?></td>

                                <td class="text-center">
                                    <?php echo date('d/m/Y', strtotime($r['borrow_date'])); ?>
                                </td>

                                <td class="text-center">
                                    <?php echo date('d/m/Y', strtotime($r['return_date'])); ?>
                                    <?php if((int)$r['total_fee'] > 0): ?>
                                        <br>
                                        <small class="text-muted">
                                            Phí: <?php echo number_format($r['total_fee']); ?>đ
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">
                                    <span class="badge bg-warning text-dark">Chờ duyệt</span>
                                </td>

                                <td class="text-center">
                                    <div class="d-flex justify-content-center gap-1 flex-wrap">
                                        <form method="POST">
                                            <input type="hidden" name="req_id" value="<?php echo $r['id']; ?>">
                                            <button 
                                                type="submit" 
                                                name="req_action" 
                                                value="approve" 
                                                class="btn btn-sm btn-success py-0"
                                                onclick="return confirm('Duyệt yêu cầu mượn sách này?');"
                                                title="Duyệt">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                        </form>

                                        <form method="POST" class="d-flex gap-1">
                                            <input type="hidden" name="req_id" value="<?php echo $r['id']; ?>">
                                            <input 
                                                type="text" 
                                                name="reject_reason" 
                                                placeholder="Lý do..." 
                                                required 
                                                class="form-control form-control-sm py-0" 
                                                style="width:95px;">
                                            <button 
                                                type="submit" 
                                                name="req_action" 
                                                value="reject" 
                                                class="btn btn-sm btn-danger py-0"
                                                onclick="return confirm('Từ chối yêu cầu này?');"
                                                title="Từ chối">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- TAB 2: ĐANG MƯỢN -->
        <div class="tab-pane fade" id="approved-pane" role="tabpanel">
            <?php if(empty($approved_reqs)): ?>
                <div class="alert alert-light border text-center text-muted py-4">
                    <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                    Hiện chưa có sách nào đang được mượn.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle">
                        <thead class="table-light text-center">
                            <tr>
                                <th>ID</th>
                                <th>Mã SV</th>
                                <th>Liên hệ</th>
                                <th>Sách</th>
                                <th>SL</th>
                                <th>Ngày mượn</th>
                                <th>Hạn trả</th>
                                <th>Trạng thái</th>
                                <th>Hành động</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach($approved_reqs as $r): 
                                $is_overdue = strtotime(date('Y-m-d')) > strtotime($r['return_date']);
                                $late_days = 0;
                                $late_fee = 0;

                                if ($is_overdue) {
                                    $late_days = floor((strtotime(date('Y-m-d')) - strtotime($r['return_date'])) / 86400);
                                    $late_fee = $late_days * 10000;
                                }
                            ?>
                            <tr>
                                <td class="text-center"><?php echo $r['id']; ?></td>

                                <td class="text-center">
                                    <div class="fw-bold text-primary">
                                        <?php echo htmlspecialchars($r['username']); ?>
                                    </div>
                                    <small class="text-muted">
                                        <?php echo htmlspecialchars($r['full_name'] ?: 'Chưa cập nhật tên'); ?>
                                    </small>
                                </td>

                                <td style="font-size: 13px;">
                                    <div class="d-flex flex-column gap-1">
                                        <?php if(!empty($r['email'])): ?>
                                            <a href="mailto:<?php echo htmlspecialchars($r['email']); ?>" class="text-decoration-none">
                                                <i class="bi bi-envelope-fill text-danger"></i>
                                                <?php echo htmlspecialchars($r['email']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">
                                                <i class="bi bi-envelope-fill"></i> N/A
                                            </span>
                                        <?php endif; ?>

                                        <?php if(!empty($r['phone'])): ?>
                                            <a href="tel:<?php echo htmlspecialchars($r['phone']); ?>" class="text-decoration-none">
                                                <i class="bi bi-telephone-fill text-success"></i>
                                                <?php echo htmlspecialchars($r['phone']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">
                                                <i class="bi bi-telephone-fill"></i> N/A
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td style="max-width:220px;" class="text-truncate" title="<?php echo htmlspecialchars($r['title']); ?>">
                                    <?php echo htmlspecialchars($r['title']); ?>
                                </td>

                                <td class="text-center"><?php echo $r['quantity']; ?></td>

                                <td class="text-center">
                                    <?php echo date('d/m/Y', strtotime($r['borrow_date'])); ?>
                                </td>

                                <td class="text-center">
                                    <?php echo date('d/m/Y', strtotime($r['return_date'])); ?>

                                    <?php if($is_overdue): ?>
                                        <br>
                                        <small class="text-danger">
                                            Trễ <?php echo $late_days; ?> ngày - 
                                            <?php echo number_format($late_fee); ?>đ
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">
                                    <span class="badge bg-success">Đang mượn</span>
                                    <?php if($is_overdue): ?>
                                        <br>
                                        <span class="badge bg-danger mt-1">Trễ hạn</span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">
                                    <form method="POST">
                                        <input type="hidden" name="req_id" value="<?php echo $r['id']; ?>">
                                        <button 
                                            type="submit" 
                                            name="req_action" 
                                            value="return" 
                                            class="btn btn-sm btn-primary py-0"
                                            onclick="return confirm('Sinh viên đã hoàn trả sách?');">
                                            <i class="bi bi-arrow-return-left"></i>
                                            Thu hồi
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>
<?php endif; ?>

            </div>
        </div>
    </main>

    <footer>
        <div class="container text-center pb-3">
            <p class="small text-muted mb-0">Hệ thống Quản lý Thư viện Số QNU - Module dành cho Thủ thư</p>
        </div>
        <div style="background: #000; text-align: center; padding: 10px 0; font-size: 12px; color: #666;">
            Copyright © 2026 TRUNG TÂM SỐ VÀ HỌC LIỆU
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>