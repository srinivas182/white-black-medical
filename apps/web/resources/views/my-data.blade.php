<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>My data</title>
<style>body{font:17px/1.5 system-ui,sans-serif;color:#16203a;max-width:46rem;margin:2rem auto;padding:0 1rem}h1{font-size:2rem;margin-bottom:0}h2{margin-top:2rem}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:.45rem .5rem .45rem 0;border-bottom:1px solid #dfe4ee;vertical-align:top}p{color:#56607a}</style>
</head>
<body>
<h1>My data</h1>
<p>Black and White Medicals, made on {{ $made }}. This file holds personal information. Keep it safe.</p>
<h2>Sign-in</h2><table><tr><th>Phone number</th><td>{{ $phone }}</td></tr></table>
<h2>People</h2><table><tr><th>Name</th><th>Birth date</th><th>Who</th></tr>@foreach ($people as $p)<tr><td>{{ $p['name'] }}</td><td>{{ $p['birth_date'] }}</td><td>{{ $p['relation'] }}</td></tr>@endforeach</table>
<h2>Your answers</h2><table><tr><th>When</th><th>For</th><th>Question</th><th>Answer</th></tr>@forelse ($answers as $a)<tr><td>{{ $a['at'] }}</td><td>{{ $a['person'] }}</td><td>{{ $a['question'] }}</td><td>{{ $a['answer'] }}</td></tr>@empty<tr><td colspan="4">No answers yet</td></tr>@endforelse</table>
@if ($workplaces)<h2>Where you work</h2><ul>@foreach ($workplaces as $w)<li>{{ $w }}</li>@endforeach</ul>@endif
<h2>What happened</h2><table>@foreach ($history as $h)<tr><td>{{ $h['at'] }}</td><td>{{ $h['what'] }}</td></tr>@endforeach</table>
@if ($requests)<h2>Requests to join with a centre</h2><ul>@foreach ($requests as $r)<li>{{ $r['centre'] }}, {{ $r['asked'] }}, {{ $r['stage'] }} {{ $r['reason'] }}</li>@endforeach</ul>@endif
@if ($visits)<h2>Visits</h2><table><tr><th>When</th><th>Who</th><th>Where</th><th>What you wrote before</th></tr>@foreach ($visits as $v)<tr><td>{{ $v['when'] }}</td><td>{{ $v['person'] }}</td><td>{{ $v['centre'] }}, {{ $v['service'] }}</td><td>{{ $v['health'] ? implode('. ', array_filter($v['health'])) : '' }}@foreach ($v['chat'] ?? [] as $line)<br>{{ $line }}@endforeach</td></tr>@endforeach</table>@endif
@foreach ($passport as $p)@if ($p['medicines'] || $p['allergies'] || $p['care'])<h2>Health passport of {{ $p['person'] }}</h2>
@if ($p['allergies'])<table><tr><th>Allergy</th><th>What happens</th></tr>@foreach ($p['allergies'] as $a)<tr><td>{{ $a['name'] }}</td><td>{{ $a['what'] ?? '' }}</td></tr>@endforeach</table>@endif
@if ($p['medicines'])<table><tr><th>Medicine</th><th>How much</th><th>Since</th><th>From</th><th>Stopped</th></tr>@foreach ($p['medicines'] as $m)<tr><td>{{ $m['name'] }}</td><td>{{ $m['how'] ?? '' }}</td><td>{{ $m['since'] ?? '' }}</td><td>{{ $m['from'] ?? '' }}</td><td>{{ $m['stopped'] }}</td></tr>@endforeach</table>@endif
@if ($p['care'])<table><tr><th>When</th><th>Where</th><th>What</th></tr>@foreach ($p['care'] as $c)<tr><td>{{ $c['at'] }}</td><td>{{ $c['centre'] }}, {{ $c['by'] }}</td><td>{{ $c['what'] }}@foreach ($c['values'] as $k => $v)<br>{{ $k }}: {{ $v }}@endforeach @foreach ($c['used'] as $u)<br>{{ $u['count'] }} × {{ $u['name'] }} {{ $u['batch'] }}@endforeach @foreach ($c['words'] as $w)<br>{{ $w }}@endforeach</td></tr>@endforeach</table>@endif @endif @endforeach
@if ($shared)<h2>Who could read your passport</h2><ul>@foreach ($shared as $s)<li>{{ $s['at'] }}: {{ $s['who'] }}, {{ $s['centre'] ?? 'code not used' }}{{ $s['by'] ? ', '.$s['by'] : '' }}. {{ implode(', ', $s['shows']) }}@if ($s['until']), until {{ $s['until'] }}@endif @foreach ($s['looks'] as $l)<br>Opened by {{ $l['name'] }}, {{ $l['at'] }}@endforeach</li>@endforeach</ul>@endif
@if ($papers)<h2>Papers</h2>@foreach ($papers as $p)<h3>{{ $p['title'] }}, {{ $p['day'] }}, {{ $p['person'] }}</h3>@if ($p['picture'])<img src="{{ $p['picture'] }}" alt="{{ $p['title'] }}" style="max-width:100%">@else<p>This picture did not fit into the file. Open it in your passport.</p>@endif @endforeach @endif
<h2>Files at medical centres</h2><p>{{ $centre_files }}</p>
</body>
</html>
