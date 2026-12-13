@extends('admin.layout')
@section('title','Website enquiries')
@section('content')
<div class="section-heading"><div><a href="{{ route('cms.index') }}">← Website workspace</a><h1>Website enquiries</h1><p class="muted">Private contact messages for this website. Review and close them after responding.</p></div></div>
<section class="card"><div class="table-scroll"><table><thead><tr><th>Contact</th><th>Message</th><th>Received</th><th>Status</th></tr></thead><tbody>@forelse($enquiries as $enquiry)<tr><td>{{ $enquiry->name }}<br>{{ $enquiry->email }}</td><td style="white-space:pre-wrap;overflow-wrap:anywhere;max-width:420px">{{ $enquiry->message }}</td><td>{{ $enquiry->created_at }}</td><td><form method="post" action="{{ route('cms.enquiry.status',$enquiry->id) }}">@csrf<select aria-label="Enquiry status" name="status">@foreach(['new','reviewed','closed'] as $status)<option value="{{ $status }}" @selected($enquiry->status===$status)>{{ ucfirst($status) }}</option>@endforeach</select><button class="button secondary">Save</button></form></td></tr>@empty<tr><td colspan="4">No enquiries received.</td></tr>@endforelse</tbody></table></div>{{ $enquiries->links() }}</section>
@endsection
