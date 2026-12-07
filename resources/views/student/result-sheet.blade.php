<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Result sheet</title>
    <style>{!! file_get_contents(resource_path('css/static/document.css')) !!}</style>
</head>
<body class="font-document text-result text-ink">
    <h1>Result sheet</h1>
    <p><strong>Learner:</strong> {{ $learner }}</p>
    <p><strong>Matric number:</strong> {{ $identifier }}</p>
    @if ($period)<p><strong>Period:</strong> {{ $period }}</p>@endif
    <p><strong>Units registered:</strong> {{ $units }}</p>
    <h2>Released results</h2>
    <!-- The seven tracks need a share each; resources/css/static/document.css carries no width utility
         for them, so the column widths stay with the table that needs them. -->
    <table class="w-full table-fixed border-collapse text-report">
        <thead>
            <tr>
                <th scope="col" style="width: 16%" class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">Code</th>
                <th scope="col" style="width: 32%" class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">Course</th>
                <th scope="col" style="width: 10%" class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">CA</th>
                <th scope="col" style="width: 10%" class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">Mid</th>
                <th scope="col" style="width: 10%" class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">Final</th>
                <th scope="col" style="width: 10%" class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">Total</th>
                <th scope="col" style="width: 12%" class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">Grade</th>
            </tr>
        </thead>
        <tbody>
        @foreach ($rows as $row)
            <tr>
                <td class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">{{ $row['code'] }}</td>
                <td class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">{{ $row['title'] }}</td>
                <td class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">{{ $row['ca'] ?? '—' }}</td>
                <td class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">{{ $row['mid'] ?? '—' }}</td>
                <td class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">{{ $row['final'] ?? '—' }}</td>
                <td class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">{{ $row['total'] }}</td>
                <td class="border-0 border-b border-solid border-rule p-cell text-left align-top wrap-break-word">{{ $row['grade'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p>Only results the examination officer has approved and published appear on this sheet.</p>
    <p>Generated {{ $generatedAt }}.</p>
</body>
</html>
