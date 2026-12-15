<?php
defined('APP_ROOT') || exit;

const IMG_ALLOWED_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

function uploads_dir(): string
{
    return APP_ROOT . '/uploads/books';
}

/** Public URL for an edition_images row (file on disk or external link). */
function image_src(array $img): string
{
    if (!empty($img['image_path'])) {
        return url('uploads/books/' . ltrim((string) $img['image_path'], '/'));
    }
    if (!empty($img['image_url']) && is_safe_image_url((string) $img['image_url'])) {
        return (string) $img['image_url'];
    }
    return placeholder_cover();
}

function placeholder_cover(): string
{
    return url('assets/img/book-placeholder.svg');
}

function edition_images(int $editionId): array
{
    return q_all('SELECT id, edition_id, image_url, image_path, sort_order FROM edition_images
                   WHERE edition_id = ? ORDER BY sort_order, id', [$editionId]);
}

/** [edition_id => cover URL] for many editions in one query. */
function edition_covers(array $editionIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $editionIds))));
    if (!$ids) return [];
    [$in, $params] = in_list($ids);
    $rows = q_all("SELECT i.edition_id, i.image_url, i.image_path FROM edition_images i
                    JOIN (SELECT edition_id, MIN(sort_order) so FROM edition_images WHERE edition_id IN $in GROUP BY edition_id) f
                      ON f.edition_id = i.edition_id AND f.so = i.sort_order
                   ORDER BY i.id", $params);
    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['edition_id']] ??= image_src($r);
    }
    return $out;
}

function is_safe_image_url(string $u): bool
{
    if (strlen($u) > 2048 || !filter_var($u, FILTER_VALIDATE_URL)) return false;
    $p = parse_url($u);
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)) return false;
    if (empty($p['host']) || isset($p['user']) || isset($p['pass'])) return false;
    return !preg_match('/[\s"\'<>`]/', $u);
}

/** Normalise $_FILES[field] (single or multiple) into a flat list. */
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || !isset($f['name'])) return [];
    if (!is_array($f['name'])) {
        $f = array_map(fn($v) => [$v], $f);
    }
    $out = [];
    foreach ($f['name'] as $i => $name) {
        if (!is_string($name) || ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $name, 'tmp_name' => (string) ($f['tmp_name'][$i] ?? ''),
                  'error' => (int) ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE), 'size' => (int) ($f['size'][$i] ?? 0)];
    }
    return $out;
}

/** Validate one upload. Returns an error string or ''. Type is detected from the bytes. */
function validate_image_upload(array $file): string
{
    $label = '"' . mb_substr($file['name'], 0, 60) . '"';
    $maxBytes = (int) config('uploads.max_mb', 5) * 1048576;
    switch ($file['error']) {
        case UPLOAD_ERR_OK: break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE: return "$label is too large.";
        case UPLOAD_ERR_PARTIAL: return "$label was only partly uploaded. Please retry.";
        default: return "$label could not be uploaded (error {$file['error']}).";
    }
    if (!is_uploaded_file($file['tmp_name'])) return "$label is not a valid upload.";
    if ($file['size'] <= 0 || $file['size'] > $maxBytes) return "$label is larger than " . config('uploads.max_mb', 5) . ' MB.';
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
    if (!isset(IMG_ALLOWED_MIME[$mime])) return "$label is not a JPG, PNG, WebP or GIF image.";
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] < 10 || $info[1] < 10 || $info[0] > 10000 || $info[1] > 10000) return "$label is not a readable image.";
    return '';
}

/**
 * Save image bytes under uploads/books/YYYY/MM with a random name.
 * With GD the image is re-encoded (strips EXIF/GPS and hidden payloads) and resized.
 * @return string path relative to uploads/books
 */
function store_image_bytes(string $bytes): string
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
    if (!isset(IMG_ALLOWED_MIME[$mime])) {
        throw new RuntimeException('Not an allowed image type');
    }
    $sub = date('Y/m');
    $dir = uploads_dir() . '/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create upload folder');
    }
    $name = random_token(16);

    if ($mime !== 'image/gif' && function_exists('imagecreatefromstring') && (function_exists('imagewebp') || function_exists('imagejpeg'))) {
        $src = @imagecreatefromstring($bytes);
        if ($src !== false) {
            $src = fix_orientation($src, $bytes, $mime);
            $w = imagesx($src);
            $h = imagesy($src);
            $scale = min(1, (int) config('uploads.max_dimension', 1600) / max($w, $h));
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);
            if (function_exists('imagewebp')) {
                $rel = "$sub/$name.webp";
                $ok = imagewebp($dst, uploads_dir() . '/' . $rel, 82);
            } else {
                $rel = "$sub/$name.jpg";
                $bg = imagecreatetruecolor($nw, $nh);
                imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
                imagecopy($bg, $dst, 0, 0, 0, 0, $nw, $nh);
                $ok = imagejpeg($bg, uploads_dir() . '/' . $rel, 85);
                imagedestroy($bg);
            }
            imagedestroy($dst);
            if ($ok) {
                @chmod(uploads_dir() . '/' . $rel, 0644);
                return $rel;
            }
        }
    }
    $rel = "$sub/$name." . IMG_ALLOWED_MIME[$mime];
    if (file_put_contents(uploads_dir() . '/' . $rel, $bytes, LOCK_EX) === false) {
        throw new RuntimeException('Could not save image');
    }
    @chmod(uploads_dir() . '/' . $rel, 0644);
    return $rel;
}

function fix_orientation($img, string $bytes, string $mime)
{
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) return $img;
    $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
    $angle = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
    if ($angle && ($r = imagerotate($img, $angle, 0))) {
        imagedestroy($img);
        return $r;
    }
    return $img;
}

function delete_image_file(?string $rel): void
{
    if (!$rel) return;
    $base = realpath(uploads_dir());
    $file = realpath(uploads_dir() . '/' . $rel);
    if ($base && $file && strpos($file, $base . DIRECTORY_SEPARATOR) === 0 && is_file($file)) {
        @unlink($file);
    }
}

function delete_image_row(array $img): void
{
    delete_image_file($img['image_path'] ?? null);
    q('DELETE FROM edition_images WHERE id = ?', [(int) $img['id']]);
}

/**
 * Attach new uploads + pasted links to an edition (max N images total).
 * @return array{added:int, errors:string[]}
 */
function attach_edition_images(int $editionId, array $files, array $urls): array
{
    $max = (int) config('uploads.max_images', 5);
    $slots = max(0, $max - (int) q_val('SELECT COUNT(*) FROM edition_images WHERE edition_id = ?', [$editionId]));
    $sort = (int) q_val('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM edition_images WHERE edition_id = ?', [$editionId]);
    $errors = [];
    $added = 0;
    if (count($files) + count($urls) > $slots) {
        $errors[] = "An edition can have at most $max images. " . (count($files) + count($urls) - $slots) . ' extra image(s) were skipped.';
    }
    foreach ($files as $file) {
        if ($slots <= 0) break;
        if ($err = validate_image_upload($file)) { $errors[] = $err; continue; }
        try {
            $rel = store_image_bytes((string) file_get_contents($file['tmp_name']));
            q('INSERT INTO edition_images (edition_id, image_path, sort_order) VALUES (?,?,?)', [$editionId, $rel, $sort++]);
            $slots--; $added++;
        } catch (Throwable $e) {
            error_log('image store failed: ' . $e->getMessage());
            $errors[] = '"' . mb_substr($file['name'], 0, 60) . '" could not be saved.';
        }
    }
    $seen = array_column(q_all('SELECT image_url FROM edition_images WHERE edition_id = ? AND image_url IS NOT NULL', [$editionId]), 'image_url');
    foreach ($urls as $u) {
        if ($slots <= 0) break;
        if (!is_safe_image_url($u)) { $errors[] = 'Not a valid http(s) image link: ' . mb_substr($u, 0, 80); continue; }
        if (in_array($u, $seen, true)) continue;
        q('INSERT INTO edition_images (edition_id, image_url, sort_order) VALUES (?,?,?)', [$editionId, $u, $sort++]);
        $seen[] = $u;
        $slots--; $added++;
    }
    return ['added' => $added, 'errors' => $errors];
}
