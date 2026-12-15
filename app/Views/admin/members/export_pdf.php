<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 18mm 12mm 16mm 12mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: <?= $small ? '7pt' : '8.5pt' ?>; color: #222; }
    .head { width: 100%; margin-bottom: 8px; border-bottom: 2px solid #1F4E79; }
    .head td { vertical-align: middle; padding-bottom: 6px; }
    .head h1 { font-size: 14pt; margin: 0; color: #1F4E79; }
    .head .sub { font-size: 8pt; color: #555; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data th { background: #1F4E79; color: #fff; text-align: left; padding: 4px 3px; border: 1px solid #1F4E79; }
    table.data td { padding: 3px; border: 1px solid #ccc; }
    table.data tr:nth-child(even) td { background: #f2f5f9; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    .foot { position: fixed; bottom: -10mm; left: 0; font-size: 7pt; color: #666; }
</style>
</head>
<body>
<div class="foot">RBC Disonais — document à usage interne, données personnelles (RGPD)</div>

<table class="head">
    <tr>
        <?php if ($logo): ?>
            <td style="width:45px"><img src="<?= $logo ?>" style="height:38px"></td>
        <?php endif; ?>
        <td>
            <h1>RBC Disonais — Liste des membres</h1>
            <div class="sub"><?= esc($subtitle) ?> · <?= count($rows) ?> membre(s) · exporté le <?= date('d/m/Y à H:i') ?></div>
        </td>
    </tr>
</table>

<table class="data">
    <thead>
        <tr>
            <?php foreach ($headers as $h): ?><th><?= esc($h) ?></th><?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <?php foreach ($row as $cell): ?><td><?= esc($cell) ?></td><?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
            <tr><td colspan="<?= count($headers) ?>" style="text-align:center">Aucun membre ne correspond aux critères.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</body>
</html>
