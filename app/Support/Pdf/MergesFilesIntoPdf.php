<?php

namespace App\Support\Pdf;

use Exception;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Putting stored files (PDFs and images) into an FPDI document: what a file
 * really is, opening a PDF that FPDI can't read as-is (junk before %PDF,
 * newer compression → converted copy), turning any image into an upright,
 * page-sized JPEG. Moved out of App\Jobs\ProcessDownload (the "download
 * attachments" feature) so the expense-claim PDF uses exactly the same
 * handling (2026-11-27).
 *
 * The using class declares:  protected $tempImageFiles = [];  protected $normalizedPdfs = [];
 */
trait MergesFilesIntoPdf
{
    /**
     * What a stored file really is: 'pdf', 'image' or null. Looks at the
     * content first — a PDF is any file with "%PDF" near the start, even with
     * a few junk bytes in front (some scanners / web downloads do that and
     * the strict check said "octet-stream", so the merge skipped the file
     * while the preview — which falls back to the extension — showed it).
     */
    protected function fileKind(string $path): ?string
    {
        $head = @file_get_contents($path, false, null, 0, 1024);
        if ($head !== false && strpos($head, '%PDF') !== false) {
            return 'pdf';
        }
        if (@getimagesize($path)) {
            return 'image';
        }
        if (function_exists('mime_content_type')) {
            $mime = (string) @mime_content_type($path);
            if ($mime === 'application/pdf') return 'pdf';
            if (str_starts_with($mime, 'image/')) return 'image';
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'pdf') return 'pdf';
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'heic', 'heif', 'tif', 'tiff'], true)) return 'image';

        return null;
    }

    /**
     * setSourceFile() with a fallback. FPDI's free parser can't read PDF 1.5+
     * files that use compressed object streams — what most scanners and phone
     * apps produce — so passports / visas / work permits saved that way were
     * silently left out of the "merge into one PDF" / "one PDF per person"
     * downloads while photos (images) came through. Retry on a copy rewritten
     * by PdfGeneratorService::tryNormalizePdf() (Node pdf-lib → Ghostscript →
     * Python), the same repair PDF templates already use.
     *
     * @return int|null page count, or null if the file can't be read at all
     */
    protected function openPdfSource($pdf, string $path): ?int
    {
        try {
            return $pdf->setSourceFile($path);
        } catch (Throwable $e) {
            Log::info("PDF needs conversion ({$path}): " . $e->getMessage());
        }

        // Junk bytes before "%PDF" (some scanners / web downloads): a copy that
        // starts at the header usually reads fine — browsers ignore the junk,
        // which is why the preview showed these files (2026-11-03).
        try {
            $head = (string) @file_get_contents($path, false, null, 0, 1024);
            $at = strpos($head, '%PDF');
            if ($at !== false && $at > 0) {
                $trimmed = tempnam(sys_get_temp_dir(), 'pdf_trim_') . '.pdf';
                $in = fopen($path, 'rb');
                $out = fopen($trimmed, 'wb');
                fseek($in, $at);
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                $this->tempImageFiles[] = $trimmed; // removed by cleanupTempImages()
                try {
                    return $pdf->setSourceFile($trimmed);
                } catch (Throwable $e) {
                    $path = $trimmed; // let the conversion below work on the cleaned copy
                }
            }
        } catch (Throwable $e) {
            // fall through to the conversion
        }

        try {
            // Convert each file once per job, even if it's used again.
            if (!isset($this->normalizedPdfs[$path])) {
                $this->normalizedPdfs[$path] = app(\App\Services\PdfGeneratorService::class)->tryNormalizePdf($path);
                $this->tempImageFiles[] = $this->normalizedPdfs[$path]; // removed by cleanupTempImages()
            }
            return $pdf->setSourceFile($this->normalizedPdfs[$path]);
        } catch (Throwable $e) {
            Log::warning("PDF could not be read even after conversion ({$path}): " . $e->getMessage());
            return null;
        }
    }

    /**
     * Converts various image formats to a standard JPEG compatible with FPDF.
     * Handles transparency (PNG/GIF) by adding a white background.
     */
    protected function normalizeImage($filePath)
    {
        try {
            if (!function_exists('imagecreatefromstring')) {
                throw new Exception("GD library not installed.");
            }

            $data = file_get_contents($filePath);
            if (!$data) return null;

            $srcImg = @imagecreatefromstring($data);
            if (!$srcImg) return null;

            // Phone photos are often stored sideways with an EXIF "rotate" tag;
            // browsers (the preview) apply it, GD does not — turn it upright here.
            $srcImg = $this->applyExifOrientation($srcImg, $this->jpegOrientation($data));

            $width = imagesx($srcImg);
            $height = imagesy($srcImg);
            unset($data);

            // Images only ever fill one A4 page here: 2480 px on the long side
            // is ~300 dpi on A4 — the same on screen and on paper, but a 12 MP
            // phone photo no longer makes the PDF (and PHP's memory) huge.
            // ZIP downloads always keep the original file.
            $maxSide = 2480;
            $scale = min(1, $maxSide / max($width, $height));
            $newW = max(1, (int) round($width * $scale));
            $newH = max(1, (int) round($height * $scale));

            // Create a new true color image
            $dstImg = imagecreatetruecolor($newW, $newH);

            // Fill with white background (handles transparency)
            $white = imagecolorallocate($dstImg, 255, 255, 255);
            imagefilledrectangle($dstImg, 0, 0, $newW, $newH, $white);

            // Copy and merge (resampled when shrinking)
            if ($scale < 1) {
                imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $width, $height);
            } else {
                imagecopy($dstImg, $srcImg, 0, 0, 0, 0, $width, $height);
            }
            imagedestroy($srcImg);
            $srcImg = null;

            // Create temp file (tempnam() also creates an empty file without
            // the .jpg suffix — remove it so it isn't left behind)
            $base = tempnam(sys_get_temp_dir(), 'img_norm_');
            $tempPath = $base . '.jpg';
            @unlink($base);

            // Save as JPEG with high quality
            imagejpeg($dstImg, $tempPath, 90);

            // Free memory (source image already destroyed above)
            imagedestroy($dstImg);

            return $tempPath;

        } catch (Throwable $e) {
            Log::error("Image normalization failed for $filePath: " . $e->getMessage());
            return null;
        }
    }

    /**
     * EXIF Orientation (1–8) of a JPEG, read straight from its APP1 segment —
     * works without PHP's exif extension. 1 (= as stored) when absent.
     */
    protected function jpegOrientation(string $data): int
    {
        if (strncmp($data, "\xFF\xD8", 2) !== 0) {
            return 1;
        }
        $pos = 2;
        $len = strlen($data);
        while ($pos + 4 <= $len && $data[$pos] === "\xFF") {
            $marker = ord($data[$pos + 1]);
            $size = unpack('n', substr($data, $pos + 2, 2))[1];
            if ($marker === 0xDA || $size < 2) {
                break; // image data starts — no EXIF before it
            }
            if ($marker === 0xE1 && substr($data, $pos + 4, 6) === "Exif\0\0") {
                $tiff = substr($data, $pos + 10, $size - 8);
                $le = substr($tiff, 0, 2) === 'II';
                $u16 = fn ($o) => unpack($le ? 'v' : 'n', substr($tiff, $o, 2))[1] ?? 0;
                $u32 = fn ($o) => unpack($le ? 'V' : 'N', substr($tiff, $o, 4))[1] ?? 0;
                if (strlen($tiff) < 8) {
                    return 1;
                }
                $ifd = $u32(4);
                $count = $ifd + 2 <= strlen($tiff) ? $u16($ifd) : 0;
                for ($i = 0; $i < $count; $i++) {
                    $entry = $ifd + 2 + $i * 12;
                    if ($entry + 12 > strlen($tiff)) {
                        break;
                    }
                    if ($u16($entry) === 0x0112) {
                        $o = $u16($entry + 8);
                        return ($o >= 1 && $o <= 8) ? $o : 1;
                    }
                }
                return 1;
            }
            $pos += 2 + $size;
        }

        return 1;
    }

    protected function applyExifOrientation($img, int $orientation)
    {
        if ($orientation <= 1 || $orientation > 8) {
            return $img;
        }
        try {
            // flips first (2, 4, 5, 7), then rotation (imagerotate turns counter-clockwise)
            if (in_array($orientation, [2, 5, 7], true)) imageflip($img, IMG_FLIP_HORIZONTAL);
            if ($orientation === 4) imageflip($img, IMG_FLIP_VERTICAL);
            $angle = match ($orientation) { 3 => 180, 5, 6 => 270, 7, 8 => 90, default => 0 };
            if ($angle) {
                $rotated = imagerotate($img, $angle, 0);
                if ($rotated) {
                    imagedestroy($img);
                    $img = $rotated;
                }
            }
        } catch (Throwable $e) {
            Log::warning('EXIF orientation not applied: ' . $e->getMessage());
        }

        return $img;
    }

    protected function cleanupTempImages()
    {
        foreach ($this->tempImageFiles as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }
        $this->tempImageFiles = [];
    }
}
