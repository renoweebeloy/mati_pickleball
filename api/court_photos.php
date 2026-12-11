<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../patterns/BehavioralPatterns.php';

$actor  = requireApiKey();
$pdo    = DatabaseSingleton::getInstance()->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

$subject = new BookingEventSubject();
$subject->attach(new AuditTrailObserver());

try {
    if ($method === 'GET') {
        $courtId = (int)($_GET['court_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM court_photos WHERE court_id = ? ORDER BY is_cover DESC, photo_id ASC");
        $stmt->execute([$courtId]);
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
    }

    if ($method === 'POST') {
        $auth    = requireOwnerOrAdmin();
        $courtId = (int)($_POST['court_id'] ?? 0);
        $caption = trim((string)($_POST['caption'] ?? ''));

        $cStmt = $pdo->prepare("SELECT * FROM courts WHERE court_id = ? LIMIT 1");
        $cStmt->execute([$courtId]);
        $court = $cStmt->fetch();
        if (!$court) jsonResponse(['success' => false, 'message' => 'Court not found.'], 404);
        if ($auth['role'] === 'owner' && (int)$court['owner_id'] !== (int)$auth['user_id']) {
            jsonResponse(['success' => false, 'message' => 'Forbidden: You can only upload photos to your own court.'], 403);
        }
        if (empty($_FILES['photos']) || empty($_FILES['photos']['name'])) {
            jsonResponse(['success' => false, 'message' => 'Please select at least one image (JPG, PNG, or WEBP).'], 422);
        }

        $uploadDir = __DIR__ . '/../uploads/courts/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);

        $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $names    = is_array($_FILES['photos']['name']) ? $_FILES['photos']['name'] : [$_FILES['photos']['name']];
        $tmpNames = is_array($_FILES['photos']['tmp_name']) ? $_FILES['photos']['tmp_name'] : [$_FILES['photos']['tmp_name']];
        $errors   = is_array($_FILES['photos']['error']) ? $_FILES['photos']['error'] : [$_FILES['photos']['error']];
        $sizes    = is_array($_FILES['photos']['size']) ? $_FILES['photos']['size'] : [$_FILES['photos']['size']];

        $hasCoverStmt = $pdo->prepare("SELECT COUNT(*) FROM court_photos WHERE court_id = ? AND is_cover = 1");
        $hasCoverStmt->execute([$courtId]);
        $hasCover = ((int)$hasCoverStmt->fetchColumn()) > 0;

        $insStmt = $pdo->prepare("INSERT INTO court_photos (court_id, file_path, caption, is_cover, uploaded_by) VALUES (?, ?, ?, ?, ?)");
        $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
        $uploadedCount = 0;

        for ($i = 0; $i < count($names); $i++) {
            if ($errors[$i] !== UPLOAD_ERR_OK || $sizes[$i] > 6 * 1024 * 1024) continue;
            $mime = $finfo ? $finfo->file($tmpNames[$i]) : mime_content_type($tmpNames[$i]);
            if (!isset($allowedMimes[$mime])) continue;

            $ext      = $allowedMimes[$mime];
            $fileName = 'court_' . $courtId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($tmpNames[$i], $uploadDir . $fileName)) {
                $relPath  = 'uploads/courts/' . $fileName;
                $isCover  = (!$hasCover && $uploadedCount === 0) ? 1 : 0;
                $photoCap = $caption !== '' ? $caption : ($court['court_name'] . ' Photo');
                $insStmt->execute([$courtId, $relPath, $photoCap, $isCover, $auth['user_id']]);
                $uploadedCount++;
            }
        }

        if ($uploadedCount === 0) {
            jsonResponse(['success' => false, 'message' => 'No valid images uploaded. Allowed: JPG, PNG, WEBP up to 6MB each.'], 422);
        }

        $subject->notify('COURT_PHOTOS_UPLOADED', [
            'court_id'       => $courtId,
            'reference_code' => $court['court_code'],
            'details'        => "Uploaded $uploadedCount photo(s) to {$court['court_name']}."
        ], $actor);

        jsonResponse(['success' => true, 'message' => "$uploadedCount court picture(s) uploaded."], 201);
    }

    if ($method === 'PUT') {
        $auth = requireOwnerOrAdmin();
        if (!$id) jsonResponse(['success' => false, 'message' => 'Photo ID is required.'], 400);
        $pStmt = $pdo->prepare("SELECT p.*, c.owner_id FROM court_photos p INNER JOIN courts c ON p.court_id = c.court_id WHERE p.photo_id = ? LIMIT 1");
        $pStmt->execute([$id]);
        $photo = $pStmt->fetch();
        if (!$photo) jsonResponse(['success' => false, 'message' => 'Photo not found.'], 404);
        if ($auth['role'] === 'owner' && (int)$photo['owner_id'] !== (int)$auth['user_id']) {
            jsonResponse(['success' => false, 'message' => 'Forbidden: Not your court photo.'], 403);
        }
        $pdo->prepare("UPDATE court_photos SET is_cover = 0 WHERE court_id = ?")->execute([$photo['court_id']]);
        $pdo->prepare("UPDATE court_photos SET is_cover = 1 WHERE photo_id = ?")->execute([$id]);
        jsonResponse(['success' => true, 'message' => 'Cover photo updated.']);
    }

    if ($method === 'DELETE') {
        $auth = requireOwnerOrAdmin();
        if (!$id) jsonResponse(['success' => false, 'message' => 'Photo ID is required.'], 400);
        $pStmt = $pdo->prepare("SELECT p.*, c.owner_id FROM court_photos p INNER JOIN courts c ON p.court_id = c.court_id WHERE p.photo_id = ? LIMIT 1");
        $pStmt->execute([$id]);
        $photo = $pStmt->fetch();
        if (!$photo) jsonResponse(['success' => false, 'message' => 'Photo not found.'], 404);
        if ($auth['role'] === 'owner' && (int)$photo['owner_id'] !== (int)$auth['user_id']) {
            jsonResponse(['success' => false, 'message' => 'Forbidden: Not your court photo.'], 403);
        }
        $pdo->prepare("DELETE FROM court_photos WHERE photo_id = ?")->execute([$id]);
        $defaults = ['uploads/courts/court_indoor_1.jpg','uploads/courts/court_outdoor_2.jpg','uploads/courts/court_night_3.jpg','uploads/courts/court_arena_4.jpg'];
        if (!in_array($photo['file_path'], $defaults, true)) {
            $diskPath = __DIR__ . '/../' . $photo['file_path'];
            if (is_file($diskPath)) @unlink($diskPath);
        }
        if ((int)$photo['is_cover'] === 1) {
            $nextStmt = $pdo->prepare("SELECT photo_id FROM court_photos WHERE court_id = ? ORDER BY photo_id ASC LIMIT 1");
            $nextStmt->execute([$photo['court_id']]);
            if ($next = $nextStmt->fetch()) {
                $pdo->prepare("UPDATE court_photos SET is_cover = 1 WHERE photo_id = ?")->execute([$next['photo_id']]);
            }
        }
        jsonResponse(['success' => true, 'message' => 'Photo removed.']);
    }

    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    handleApiException($e);
}
?>
