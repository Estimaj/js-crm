<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Nine client files spread over the first demo Clients. The factory's path
 * points at nothing, so each file gets a small placeholder PDF on the private
 * disk and the attachment opens from the Client's page. Called by DemoSeeder
 * after the Clients exist.
 */
class ClientFilesDemoSeeder extends Seeder
{
    /** Document names, one file each, given to the Clients in id order. */
    private const NAMES = [
        'consentimento.pdf',
        'ficha-de-cliente.pdf',
        'teste-de-alergia.pdf',
        'consentimento-rgpd.pdf',
        'ficha-de-coloracao.pdf',
        'orcamento.pdf',
        'consentimento.pdf',
        'teste-de-alergia.pdf',
        'ficha-de-cliente.pdf',
    ];

    public function run(): void
    {
        $uploader = User::where('email', 'test@example.com')->firstOrFail();
        $clients = Client::orderBy('id')->take(count(self::NAMES))->get();
        $disk = Storage::disk('local');

        foreach ($clients as $index => $client) {
            $name = self::NAMES[$index];
            $bytes = $this->placeholderPdf($name);
            $path = 'client-files/demo-'.$client->id.'-'.$name;

            $disk->put($path, $bytes);

            ClientFile::factory()->for($client)->create([
                'original_name' => $name,
                'storage_path' => $path,
                'size_bytes' => strlen($bytes),
                'uploaded_by' => $uploader->id,
            ]);
        }
    }

    /** The smallest valid one-page PDF, with the document name as its text. */
    private function placeholderPdf(string $name): string
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], 'Demo: '.$name);
        $stream = 'BT /F1 18 Tf 72 720 Td ('.$text.') Tj ET';

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1).' 0 obj'."\n".$object."\nendobj\n";
        }

        $size = count($objects) + 1;
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".$size."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size ".$size." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
