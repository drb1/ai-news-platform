@extends('admin.layout')
@section('title','Monitoring')
@section('content')
<h1>Application and AI monitoring</h1><section class="card cms-panel"><h2>Last 30 days</h2>
<p>AI attempts: {{ $totals->attempts }} · Recorded input tokens: {{ number_format($totals->input_tokens??0) }} · Output tokens: {{ number_format($totals->output_tokens??0) }} · Average measured duration: {{ round(($totals->avg_ms??0)/1000,1) }} s</p>
<p>Today: {{ $daily }} / {{ config('lnn.ai_daily_attempt_limit') }} editorial attempt limit. Token threshold: {{ number_format(config('lnn.ai_daily_token_limit')) }}. Token totals omit uninstrumented provider calls and are not an invoice.</p>
@foreach($status as $key=>$total)<p>{{ ucfirst($key) }}: {{ $total }}</p>@endforeach
@if($oldestPending)<p>Oldest pending job: {{ $oldestPending }}. If jobs remain queued, check the news-ai worker process.</p>@endif
<p>Queue: {{ $queue }} · Vector backend: {{ $vector }} · Image processing: {{ $gd?'Available':'GD with WebP required' }}</p>
</section><section class="card cms-panel"><h2>Recent jobs</h2><div class="table-scroll"><table><thead><tr><th>Article</th><th>Feature</th><th>Status</th><th>Tokens in/out</th><th>Duration</th><th>Error</th></tr></thead><tbody>@foreach($recent as $job)<tr><td>{{ $job->article_id }}</td><td>{{ $job->kind }}</td><td>{{ $job->status }}</td><td>{{ $job->input_tokens??'—' }} / {{ $job->output_tokens??'—' }}</td><td>{{ $job->duration_ms??'—' }} ms</td><td>{{ $job->error_code??'—' }}</td></tr>@endforeach</tbody></table></div>{{ $recent->links() }}</section>
@endsection