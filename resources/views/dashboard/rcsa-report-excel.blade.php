<html>
<head>
    <meta charset="UTF-8">
    <style>
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #94a3b8; padding: 6px 8px; vertical-align: top; font-size: 11px; }
        th { background: #e2e8f0; font-weight: 700; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        p { font-size: 11px; margin: 0 0 12px; color: #475569; }
    </style>
</head>
<body>
    <h1>{{ $report['period'] ?? 'RCSA Report' }} · {{ $report['branch'] ?? '' }}</h1>
    <p>
        Status: {{ strtoupper($report['status'] ?? '') }}
        · YES {{ $report['yes'] ?? 0 }}
        · NO {{ $report['no'] ?? 0 }}
        · N/A {{ $report['na'] ?? 0 }}
        · N/E {{ $report['ne'] ?? 0 }}
        · Rate {{ $report['rate'] ?? 0 }}%
        @if (!empty($report['submittedAt']))
            · Submitted {{ $report['submittedAt'] }}
        @endif
    </p>
    <table>
        <thead>
            <tr>
                <th>Category</th>
                <th>Item</th>
                <th>Status</th>
                <th>Remarks</th>
                <th>Action Plan</th>
                <th>Target Date</th>
            </tr>
        </thead>
        <tbody>
            @foreach (($report['items'] ?? []) as $item)
                <tr>
                    <td>{{ $item['category'] ?? '' }}</td>
                    <td>{{ $item['item'] ?? '' }}</td>
                    <td>{{ $item['status'] ?? '' }}</td>
                    <td>{{ $item['remarks'] ?? '' }}</td>
                    <td>{{ $item['actionPlan'] ?? '' }}</td>
                    <td>{{ $item['targetDate'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
