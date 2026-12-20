<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <title>รายงาน {{ $project['name'] }} {{ $filters['from'] }} ถึง {{ $filters['to'] }}</title>
    <link rel="stylesheet" href="/fonts/anuphan/anuphan.css">
    <style>
        body{font-family:Anuphan,sans-serif;color:#172b35;margin:2rem;font-size:14px}
        table{width:100%;border-collapse:collapse}
        th,td{border-bottom:1px solid #cbd5e1;padding:8px;text-align:left}
        td.text-right,th.text-right{text-align:right}
        button{float:right;border:none;background:#0f766e;color:white;border-radius:2rem;padding:.7rem 1rem;cursor:pointer}
        tr{break-inside:avoid}
        @media print{button{display:none}body{margin:0}}
    </style>
</head>
<body>
    <button onclick="window.print()">พิมพ์ / บันทึก PDF</button>
    <h1>{{ $project['name'] }}</h1>
    <p>รายงาน{{ $filters['group']==='department' ? 'รวมรายหน่วยงาน' : 'รายบุคคล' }} · {{ $filters['from'] }} ถึง {{ $filters['to'] }}</p>
    @include('admin.report-table')
</body>
</html>
