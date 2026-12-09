<?php

/**
 * Genera la guía de prueba de incidente mayor para Fernando (DOCX + PDF + HTML).
 * Ejecutar: php docs/manual-ticket/generar_guia_prueba_im.php
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;

Settings::setOutputEscapingEnabled(true);

$baseName = 'Guia_Prueba_Incidente_Mayor_Fernando';
$outDir = __DIR__;

$htmlBody = <<<'HTML'
<style>
body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11pt; color: #222; line-height: 1.35; }
h1 { color: #1F4E79; font-size: 18pt; margin: 0 0 8px; }
h2 { color: #2E75B6; font-size: 13pt; margin: 18px 0 6px; border-bottom: 1px solid #ccc; padding-bottom: 2px; }
h3 { color: #2E75B6; font-size: 11.5pt; margin: 12px 0 4px; }
p, li { margin: 4px 0; }
.meta { color: #555; margin: 2px 0; }
code { font-family: DejaVu Sans Mono, monospace; font-size: 9.5pt; background: #f3f3f3; padding: 1px 4px; }
ul { margin: 4px 0 8px 18px; padding: 0; }
</style>

<h1>Probar incidente mayor nativo en Tickets (Anita)</h1>
<p class="meta"><strong>Para:</strong> Fernando</p>
<p class="meta"><strong>Fecha:</strong> 9 de diciembre de 2026</p>
<p class="meta"><strong>De:</strong> Sergio</p>

<p>Qued&oacute; implementado el soporte nativo de incidente mayor en el m&oacute;dulo de Tickets.
Reemplaza el workaround de poner <code>[IM]</code> en el t&iacute;tulo. Abajo: qu&eacute; cambi&oacute;, c&oacute;mo probarlo y qu&eacute; mirar.</p>

<h2>1. Qu&eacute; se hizo</h2>
<ul>
<li>Marca nativa en Adm. de Tickets (tilde &quot;Incidente mayor&quot;). No es un estado m&aacute;s: el ticket sigue Pendiente / En ejecuci&oacute;n / Finalizado.</li>
<li>Solapa &quot;Incidente mayor&quot; con bit&aacute;cora: qu&eacute; se hizo, qu&eacute; queda pendiente, pr&oacute;ximo aviso (fecha/hora).</li>
<li>Mails configurables (sin tocar c&oacute;digo) en Configuraci&oacute;n -&gt; Avisos por m&oacute;dulo: Declaraci&oacute;n de incidente mayor y Avance de incidente mayor. Destinatario inicial: soporte@grupoagg.com.</li>
<li>Historia con fecha y hora (antes solo d&iacute;a).</li>
<li>Si una tarea pasa a En ejecuci&oacute;n, la cabecera del ticket tambi&eacute;n (y queda en historia).</li>
<li>En el listado: columna IM y filtro QBE.</li>
<li>Endpoint para el Dashboard KPI (ya no hace falta leer el t&iacute;tulo [IM]).</li>
<li>Manual de tickets actualizado a v1.1 (secci&oacute;n 9).</li>
</ul>
<p>Los 2 tickets viejos con <code>[IM]</code> ya se migraron a la marca nativa y se les limpi&oacute; el prefijo del t&iacute;tulo.</p>

<h2>2. C&oacute;mo probarlo (paso a paso)</h2>

<h3>A. Declarar un IM</h3>
<ul>
<li>Entrar a M&oacute;dulo de Tickets -&gt; Adm. de Tickets.</li>
<li>Abrir un ticket en curso (o crear uno de prueba).</li>
<li>En Datos principales, tildar Incidente mayor -&gt; Actualizar.</li>
<li>Verificar: en Historia aparece &quot;Ticket marcado como incidente mayor&quot; con fecha/hora; llega mail de Declaraci&oacute;n de incidente mayor; en el listado, columna IM = S&iacute;.</li>
</ul>

<h3>B. Cargar un avance</h3>
<ul>
<li>En el mismo ticket, solapa Incidente mayor.</li>
<li>Completar: Qu&eacute; se hizo (obligatorio), Qu&eacute; queda pendiente, Pr&oacute;ximo aviso (fecha/hora).</li>
<li>Guardar avance y notificar.</li>
<li>Verificar: aparece en la tabla de la solapa; queda resumen en Historia; llega mail de Avance de incidente mayor con hecho / pendiente / pr&oacute;ximo aviso.</li>
</ul>

<h3>C. Sync de &quot;En ejecuci&oacute;n&quot;</h3>
<ul>
<li>En una tarea del ticket, cambiar el estado a En ejecuci&oacute;n.</li>
<li>Verificar que el Estado del ticket (cabecera) tambi&eacute;n pasa a En ejecuci&oacute;n y que hay entrada en Historia tipo &quot;sincronizado desde tarea&quot;.</li>
</ul>

<h3>D. Filtro en listado</h3>
<ul>
<li>En Adm. de Tickets, filtrar por incidente mayor (QBE: IM / es_incidente_mayor = 1).</li>
<li>Deber&iacute;an verse solo los marcados.</li>
</ul>

<h3>E. Destinatarios (opcional)</h3>
<ul>
<li>Ir a Configuraci&oacute;n -&gt; Avisos por m&oacute;dulo.</li>
<li>Editar destinatarios de Declaraci&oacute;n de incidente mayor y Avance de incidente mayor.</li>
<li>Volver a declarar o cargar un avance y confirmar que llega a las nuevas direcciones.</li>
</ul>

<h3>F. KPI / Dashboard (si lo van a cablear)</h3>
<p>Interno (logueado): <code>GET /ticket/incidente_mayor/kpi</code></p>
<p>Externo: <code>GET /api/v1/ticket/incidente-mayor/kpi</code></p>
<p>Header: <code>Authorization: Bearer &lt;TICKET_IM_KPI_TOKEN&gt;</code> (variable de entorno <code>TICKET_IM_KPI_TOKEN</code>).</p>
<p>El JSON trae: abiertos, sin avance, con pr&oacute;ximo aviso vencido, &uacute;ltimo avance y link a la ficha.</p>

<h3>G. Manual</h3>
<p>M&oacute;dulo de Tickets -&gt; Manual (o <code>/ticket/manual</code>), versi&oacute;n 1.1, secci&oacute;n 9. Incidente mayor.</p>

<h2>3. Qu&eacute; no deber&iacute;a pasar</h2>
<ul>
<li>No hace falta escribir <code>[IM]</code> en el t&iacute;tulo.</li>
<li>Marcar IM no deber&iacute;a cambiar solo el estado del ticket.</li>
<li>Desde Carga de Tickets (usuario final) no se marca/desmarca IM; solo desde Administraci&oacute;n.</li>
<li>Al desmarcar IM, debe quedar en Historia &quot;Se quit&oacute; la marca...&quot; (probar tambi&eacute;n ese caso).</li>
</ul>

<h2>4. Casos borde &uacute;tiles</h2>
<ul>
<li>Marcar IM -&gt; guardar avance -&gt; desmarcar IM -&gt; intentar otro avance (deber&iacute;a rechazar hasta volver a marcar y guardar).</li>
<li>Ticket Finalizado/Suspendido: una tarea en En ejecuci&oacute;n no deber&iacute;a pisar ese estado de cabecera.</li>
<li>Ticket IM finalizado: deja de figurar como abierto en el KPI (solo_abiertos).</li>
</ul>

<p>Si algo falla, anot&aacute;: n&uacute;mero de ticket, paso, y si el mail sali&oacute; o no.</p>
<p>Gracias,<br>Sergio</p>
HTML;

$htmlPath = $outDir.'/'.$baseName.'.html';
file_put_contents(
    $htmlPath,
    '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Guia prueba incidente mayor</title></head><body>'
    .$htmlBody
    .'</body></html>'
);

$pdfPath = $outDir.'/'.$baseName.'.pdf';
Pdf::loadHTML(
    '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"></head><body>'.$htmlBody.'</body></html>'
)->setPaper('a4')->save($pdfPath);

// DOCX con textos planos (sin listas numeradas de PhpWord ni HTML import).
$phpWord = new PhpWord();
$phpWord->setDefaultFontName('Calibri');
$phpWord->setDefaultFontSize(11);
$section = $phpWord->addSection([
    'marginTop' => 1000,
    'marginBottom' => 1000,
    'marginLeft' => 1100,
    'marginRight' => 1100,
]);

$h1 = ['bold' => true, 'size' => 18, 'color' => '1F4E79'];
$h2 = ['bold' => true, 'size' => 13, 'color' => '2E75B6'];
$h3 = ['bold' => true, 'size' => 12, 'color' => '2E75B6'];
$meta = ['size' => 10, 'color' => '555555'];
$normal = ['size' => 11];

$addP = static function ($section, string $text, array $font = [], array $para = []) use ($normal): void {
    $section->addText($text, $font ?: $normal, $para);
};

$addBullet = static function ($section, string $text) use ($normal): void {
    $section->addText('- '.$text, $normal, ['spaceAfter' => 60]);
};

$addP($section, 'Probar incidente mayor nativo en Tickets (Anita)', $h1, ['alignment' => Jc::LEFT, 'spaceAfter' => 120]);
$addP($section, 'Para: Fernando', $meta);
$addP($section, 'Fecha: 9 de diciembre de 2026', $meta);
$addP($section, 'De: Sergio', $meta, ['spaceAfter' => 160]);

$addP($section, 'Quedó implementado el soporte nativo de incidente mayor en el módulo de Tickets. Reemplaza el workaround de poner [IM] en el título. Abajo: qué cambió, cómo probarlo y qué mirar.', $normal, ['spaceAfter' => 160]);

$addP($section, '1. Qué se hizo', $h2, ['spaceBefore' => 120, 'spaceAfter' => 80]);
foreach ([
    'Marca nativa en Adm. de Tickets (tilde "Incidente mayor"). No es un estado más: el ticket sigue Pendiente / En ejecución / Finalizado.',
    'Solapa "Incidente mayor" con bitácora: qué se hizo, qué queda pendiente, próximo aviso (fecha/hora).',
    'Mails configurables (sin tocar código) en Configuración -> Avisos por módulo: Declaración de incidente mayor y Avance de incidente mayor. Destinatario inicial: soporte@grupoagg.com.',
    'Historia con fecha y hora (antes solo día).',
    'Si una tarea pasa a En ejecución, la cabecera del ticket también (y queda en historia).',
    'En el listado: columna IM y filtro QBE.',
    'Endpoint para el Dashboard KPI (ya no hace falta leer el título [IM]).',
    'Manual de tickets actualizado a v1.1 (sección 9).',
] as $item) {
    $addBullet($section, $item);
}
$addP($section, 'Los 2 tickets viejos con [IM] ya se migraron a la marca nativa y se les limpió el prefijo del título.', $normal, ['spaceBefore' => 80, 'spaceAfter' => 120]);

$addP($section, '2. Cómo probarlo (paso a paso)', $h2, ['spaceBefore' => 120, 'spaceAfter' => 80]);

$addP($section, 'A. Declarar un IM', $h3, ['spaceBefore' => 80, 'spaceAfter' => 60]);
foreach ([
    'Entrar a Módulo de Tickets -> Adm. de Tickets.',
    'Abrir un ticket en curso (o crear uno de prueba).',
    'En Datos principales, tildar Incidente mayor -> Actualizar.',
    'Verificar: en Historia aparece "Ticket marcado como incidente mayor" con fecha/hora; llega mail de Declaración; en el listado, columna IM = Sí.',
] as $item) {
    $addBullet($section, $item);
}

$addP($section, 'B. Cargar un avance', $h3, ['spaceBefore' => 80, 'spaceAfter' => 60]);
foreach ([
    'En el mismo ticket, solapa Incidente mayor.',
    'Completar: Qué se hizo (obligatorio), Qué queda pendiente, Próximo aviso (fecha/hora).',
    'Guardar avance y notificar.',
    'Verificar: aparece en la tabla; queda resumen en Historia; llega mail de Avance.',
] as $item) {
    $addBullet($section, $item);
}

$addP($section, 'C. Sync de "En ejecución"', $h3, ['spaceBefore' => 80, 'spaceAfter' => 60]);
foreach ([
    'En una tarea del ticket, cambiar el estado a En ejecución.',
    'Verificar que el Estado del ticket (cabecera) también pasa a En ejecución y hay entrada en Historia tipo "sincronizado desde tarea".',
] as $item) {
    $addBullet($section, $item);
}

$addP($section, 'D. Filtro en listado', $h3, ['spaceBefore' => 80, 'spaceAfter' => 60]);
foreach ([
    'En Adm. de Tickets, filtrar por incidente mayor (QBE: IM / es_incidente_mayor = 1).',
    'Deberían verse solo los marcados.',
] as $item) {
    $addBullet($section, $item);
}

$addP($section, 'E. Destinatarios (opcional)', $h3, ['spaceBefore' => 80, 'spaceAfter' => 60]);
foreach ([
    'Ir a Configuración -> Avisos por módulo.',
    'Editar destinatarios de Declaración y Avance de incidente mayor.',
    'Volver a declarar o cargar un avance y confirmar que llega a las nuevas direcciones.',
] as $item) {
    $addBullet($section, $item);
}

$addP($section, 'F. KPI / Dashboard (si lo van a cablear)', $h3, ['spaceBefore' => 80, 'spaceAfter' => 60]);
$addP($section, 'Interno (logueado): GET /ticket/incidente_mayor/kpi');
$addP($section, 'Externo: GET /api/v1/ticket/incidente-mayor/kpi');
$addP($section, 'Header: Authorization: Bearer TICKET_IM_KPI_TOKEN (variable de entorno TICKET_IM_KPI_TOKEN).');
$addP($section, 'El JSON trae: abiertos, sin avance, con próximo aviso vencido, último avance y link a la ficha.', $normal, ['spaceAfter' => 80]);

$addP($section, 'G. Manual', $h3, ['spaceBefore' => 80, 'spaceAfter' => 60]);
$addP($section, 'Módulo de Tickets -> Manual (o /ticket/manual), versión 1.1, sección 9. Incidente mayor.', $normal, ['spaceAfter' => 120]);

$addP($section, '3. Qué no debería pasar', $h2, ['spaceBefore' => 120, 'spaceAfter' => 80]);
foreach ([
    'No hace falta escribir [IM] en el título.',
    'Marcar IM no debería cambiar solo el estado del ticket.',
    'Desde Carga de Tickets (usuario final) no se marca/desmarca IM; solo desde Administración.',
    'Al desmarcar IM, debe quedar en Historia "Se quitó la marca..." (probar también ese caso).',
] as $item) {
    $addBullet($section, $item);
}

$addP($section, '4. Casos borde útiles', $h2, ['spaceBefore' => 120, 'spaceAfter' => 80]);
foreach ([
    'Marcar IM -> guardar avance -> desmarcar IM -> intentar otro avance (debería rechazar hasta volver a marcar y guardar).',
    'Ticket Finalizado/Suspendido: una tarea en En ejecución no debería pisar ese estado de cabecera.',
    'Ticket IM finalizado: deja de figurar como abierto en el KPI (solo_abiertos).',
] as $item) {
    $addBullet($section, $item);
}

$addP($section, 'Si algo falla, anotá: número de ticket, paso, y si el mail salió o no.', $normal, ['spaceBefore' => 160]);
$addP($section, 'Gracias,', $normal, ['spaceBefore' => 120]);
$addP($section, 'Sergio');

$docxPath = $outDir.'/'.$baseName.'.docx';
IOFactory::createWriter($phpWord, 'Word2007')->save($docxPath);

echo "Generado:\n";
echo "  Word: {$docxPath}\n";
echo "  PDF:  {$pdfPath}\n";
echo "  HTML: {$htmlPath}\n";
