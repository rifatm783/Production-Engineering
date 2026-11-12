<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 28px 30px 40px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1B2433; }
    .head { border-bottom: 2px solid #1E3A66; padding-bottom: 8px; margin-bottom: 12px; }
    .org { font-size: 9px; color: #5B6576; }
    h1 { font-size: 15px; margin: 4px 0 2px; color: #0F2240; }
    .sub { color: #5B6576; font-size: 9px; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #1E3A66; color: #fff; text-align: left; padding: 5px 6px; font-size: 8.5px; }
    td { padding: 4px 6px; border-bottom: 1px solid #DDE2EA; vertical-align: top; }
    tr:nth-child(even) td { background: #F7F8FA; }
    .r { text-align: right; }
    .foot { position: fixed; bottom: -26px; left: 0; right: 0; font-size: 8px; color: #5B6576; }
    .sign { margin-top: 28px; width: 220px; float: right; text-align: center; }
</style>
</head>
<body>
<div class="head">
    <div class="org">PT ITO Seisakusho Armada · Departemen Maintenance · Production Engineering</div>
    <h1>{{ $title }}</h1>
    <div class="sub">{{ $subtitle }}</div>
</div>
<table>
    <thead><tr><th>No.</th>@foreach ($columns as [$label, $align])<th class="{{ $align === 'r' ? 'r' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($rows as $i => $row)
        <tr><td>{{ $i + 1 }}</td>@foreach (array_values($row) as $j => $cell)<td class="{{ $columns[$j][1] === 'r' ? 'r' : '' }}">{{ $cell }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($columns) + 1 }}">Tidak ada data.</td></tr>
    @endforelse
    </tbody>
</table>
<div class="sign">
    Mengetahui,<br><br><br><br>
    ( ______________________ )<br>Admin/Supervisor
</div>
<div class="foot">Dicetak oleh {{ $printedBy }} dari Sistem Informasi Persediaan Spare Part Dies</div>
</body>
</html>
