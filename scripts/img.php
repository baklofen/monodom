<?php
// Картинки для сайта: webp нескольких ширин. Запуск — через scripts/img.sh (внутри контейнера web).
// php img.php <папка-назначения> <quality> <ширины через запятую> <файл...>
[, $dest, $quality, $widths] = $argv;
$files = array_slice($argv, 4);
$widths = array_filter(array_map('intval', explode(',', $widths)));
sort($widths);
if (!function_exists('imagewebp')) { fwrite(STDERR, "GD без WebP\n"); exit(1); }
@mkdir($dest, 0775, true);
foreach ($files as $f) {
	$info = @getimagesize($f);
	$img = match ($info[2] ?? 0) {
		IMAGETYPE_JPEG => imagecreatefromjpeg($f),
		IMAGETYPE_PNG => imagecreatefrompng($f),
		IMAGETYPE_WEBP => imagecreatefromwebp($f),
		default => null,
	};
	if (!$img) { fwrite(STDERR, "пропущен (не jpg/png/webp): $f\n"); continue; }
	if (($info[2] ?? 0) === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
		$o = @exif_read_data($f)['Orientation'] ?? 1;
		$img = match ($o) { 3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img };
	}
	imagepalettetotruecolor($img);
	imagealphablending($img, true);
	imagesavealpha($img, true);
	$w = imagesx($img);
	$name = strtolower(trim(preg_replace('~[^a-z0-9]+~i', '-', pathinfo($f, PATHINFO_FILENAME)), '-')) ?: 'image-' . substr(md5($f), 0, 6);
	$sizes = array_values(array_unique(array_map(fn($x) => min($x, $w), $widths ?: [$w])));
	foreach ($sizes as $s) {
		$r = $s < $w ? imagescale($img, $s, -1, IMG_BICUBIC) : $img;
		imagewebp($r, "$dest/$name-$s.webp", (int)$quality);
		if ($s === end($sizes)) imagewebp($r, "$dest/$name.webp", (int)$quality);
	}
	echo "$name: " . implode(', ', $sizes) . "\n";
}
