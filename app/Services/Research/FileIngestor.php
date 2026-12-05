<?php

namespace App\Services\Research;

use App\Models\Source;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads owner uploads. PDFs and text files are parsed locally; images (and
 * scanned PDFs) are transcribed by Gemini, which is told to copy visible
 * text exactly and never to guess.
 */
class FileIngestor
{
    private const TRANSCRIBE_SYSTEM = <<<'TXT'
You transcribe business documents and photos for a website builder.
Rules:
- Copy visible text EXACTLY as written (keep prices, numbers, spelling). Do not translate, correct or complete it.
- If text is unreadable, write [unreadable] rather than guessing.
- Never add information that is not visible.
- "description" is one short neutral sentence describing what the image shows (for alt text); no marketing language, no guesses about quality.
TXT;

    public function __construct(
        private GeminiClient $ai,
        private PageFetcher $fetcher,
    ) {}

    public function ingest(Source $source): void
    {
        try {
            match ($source->kind) {
                Source::KIND_PDF => $this->ingestPdf($source),
                Source::KIND_IMAGE => $this->ingestImage($source),
                default => $this->ingestText($source),
            };
        } catch (Throwable $e) {
            $source->update(['status' => Source::STATUS_FAILED, 'status_message' => 'Could not read file: '.Str::limit($e->getMessage(), 200)]);
        }
    }

    private function ingestText(Source $source): void
    {
        $text = (string) Storage::disk('local')->get((string) $source->file_path);
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8, Windows-1252');
        $this->finish($source, trim($text), 'Text file');
    }

    private function ingestPdf(Source $source): void
    {
        $bytes = (string) Storage::disk('local')->get((string) $source->file_path);
        $text = $this->fetcher->pdfText($bytes);

        if (mb_strlen($text) >= 40) {
            $this->finish($source, $text, 'PDF');

            return;
        }

        // Probably a scanned PDF: let the model read the pages.
        if (strlen($bytes) > 15_000_000) {
            $source->update(['status' => Source::STATUS_FAILED, 'status_message' => 'Scanned PDF is too large to read (max 15 MB).']);

            return;
        }

        $result = $this->transcribe($source, 'application/pdf', $bytes);
        $this->finish($source, $result['visible_text'], 'Scanned PDF', ['ai_description' => $result['description']]);
    }

    private function ingestImage(Source $source): void
    {
        $bytes = (string) Storage::disk('local')->get((string) $source->file_path);
        [$mime, $bytes] = $this->shrinkForAi((string) $source->mime, $bytes);
        $result = $this->transcribe($source, $mime, $bytes);

        $photoKind = match ($result['kind']) {
            'price_list', 'menu', 'document', 'business_card' => 'document',
            'logo' => 'logo',
            default => 'photo',
        };

        $meta = array_merge($source->meta ?? [], [
            'image_kind' => $result['kind'],
            'photo_kind' => $photoKind,
            'ai_description' => $result['description'],
        ]);

        $text = trim($result['visible_text']);
        $source->update([
            'status' => Source::STATUS_OK,
            'content' => $text !== '' ? "TEXT VISIBLE IN IMAGE:\n".$text : null,
            'title' => $source->original_name,
            'meta' => $meta,
            'fetched_at' => now(),
            'status_message' => $text === '' ? 'Photo (no text) – available for the gallery.' : null,
        ]);
    }

    /**
     * @return array{kind: string, visible_text: string, description: string}
     */
    private function transcribe(Source $source, string $mime, string $bytes): array
    {
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'kind' => ['type' => 'STRING', 'enum' => ['price_list', 'menu', 'document', 'business_card', 'logo', 'storefront', 'interior', 'product', 'food', 'people', 'other']],
                'visible_text' => ['type' => 'STRING', 'description' => 'All readable text, exactly as written, line by line. Empty string if none.'],
                'description' => ['type' => 'STRING'],
            ],
            'required' => ['kind', 'visible_text', 'description'],
        ];

        $result = $this->ai->json('transcribe_file', self::TRANSCRIBE_SYSTEM, [
            GeminiClient::filePart($mime, $bytes),
            GeminiClient::textPart('Transcribe this file uploaded by the business owner.'),
        ], $schema, $source->project_id, 0.0);

        return [
            'kind' => (string) ($result['kind'] ?? 'other'),
            'visible_text' => (string) ($result['visible_text'] ?? ''),
            'description' => Str::limit((string) ($result['description'] ?? ''), 200),
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function finish(Source $source, string $text, string $title, array $meta = []): void
    {
        $source->update([
            'status' => $text !== '' ? Source::STATUS_OK : Source::STATUS_FAILED,
            'status_message' => $text !== '' ? null : 'No readable text found in this file.',
            'content' => $text !== '' ? Str::limit($text, 20000) : null,
            'title' => $source->original_name ?: $title,
            'meta' => array_merge($source->meta ?? [], $meta),
            'fetched_at' => now(),
        ]);
    }

    /**
     * Phone photos are large; a 1600px JPEG is plenty for reading text.
     *
     * @return array{0: string, 1: string}
     */
    private function shrinkForAi(string $mime, string $bytes): array
    {
        if (! function_exists('imagecreatefromstring') || strlen($bytes) < 1_500_000) {
            return [$mime, $bytes];
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return [$mime, $bytes];
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 1600 / max($width, $height));
        $resized = imagescale($image, (int) ($width * $scale), (int) ($height * $scale));

        ob_start();
        imagejpeg($resized ?: $image, null, 85);
        $jpeg = (string) ob_get_clean();

        return ['image/jpeg', $jpeg];
    }
}
