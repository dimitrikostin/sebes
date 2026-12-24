<?php

namespace App\Http\Controllers;

use App\Security\Vault;
use App\Services\Groups;
use App\Services\Journal;
use App\Services\Ledger;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

/** Сохранённые себесы и счета таблицей в PDF. На диск сервера документ не пишется. */
class ExportController
{
    public function __invoke(Vault $vault, Ledger $ledger, Groups $groups, Journal $journal): Response
    {
        $vault->requireOpen();
        $now = now();

        $html = view('pdf.accounts', [
            'costs' => $ledger->costs(),
            'sections' => $groups->sections()->filter(fn ($s) => $s['accounts']->isNotEmpty()),
            'user' => $vault->user()->name(),
            'at' => $now->format('d.m.Y H:i'),
        ])->render();

        $pdf = new Dompdf($this->options());
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(500, 806, '{PAGE_NUM} из {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8, [0.35, 0.42, 0.3]);

        $journal->write('export');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="sebes-'.$now->format('Y-m-d-Hi').'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function options(): Options
    {
        // Здесь лежат только метрики и временные куски шрифта, не данные.
        $dir = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($dir, 0700);

        // Названия вводят люди: никаких внешних ресурсов и кода внутри документа.
        return (new Options)
            ->setIsRemoteEnabled(false)
            ->setIsPhpEnabled(false)
            ->setIsJavascriptEnabled(false)
            ->setAllowedProtocols([])
            ->setDefaultFont('DejaVu Sans')
            ->setFontCache($dir)
            ->setTempDir($dir);
    }
}
