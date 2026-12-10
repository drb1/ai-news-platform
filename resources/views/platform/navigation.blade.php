@php
 $groups=[
 'Workspace'=>[['platform.index','Overview','platform.index'],['platform.organisations','Publishers','platform.organisations*|platform.organisation|platform.publisherStorage.*|platform.sites.*|platform.owners.*']],
 'Infrastructure'=>[['platform.server.index','Server & storage','platform.server.*']],
 'Billing'=>[['platform.plans','Software plans','platform.plans|platform.prices.*'],['platform.orders','Licence orders','platform.orders']],
 ];
 if(!config('remote.mode')){
  $groups['Workspace'][]=['platform.enquiries','Publisher enquiries','platform.enquiries'];
  $groups['Infrastructure'][]=['platform.cdn.index','CDN management','platform.cdn.*'];
  $groups['Infrastructure'][]=['platform.cloudStorage.index','Cloud storage','platform.cloudStorage.*'];
  $groups['Infrastructure'][]=['platform.hosting.index','Hosting & quotas','platform.hosting.index|platform.hosting.pool.*|platform.hosting.allocation.*|platform.hosting.quota'];
  $groups['Infrastructure'][]=['platform.hosting.operations','Health & alerts','platform.hosting.operations'];
  $groups['Billing'][]=['platform.hosting.commercial','Hosting subscriptions','platform.hosting.commercial'];
  $groups['Billing'][]=['platform.commercial.index','Customers & orders','platform.commercial.index|platform.commercial.order.*|platform.commercial.ticket'];
  $groups['Billing'][]=['platform.commercial.invoices','Invoices','platform.commercial.invoices'];
  $groups['Settings']=[['platform.globalAi.index','AI services','platform.globalAi.*']];
  $groups['Advanced']=[['platform.remote.index','Dedicated servers','platform.remote.*'],['platform.commercial.business','Revenue & resellers','platform.commercial.business'],['platform.commercial.terms','Agreements & promotions','platform.commercial.terms']];
 }
 $groups['Advanced'][]=['platform.audit','Audit trail','platform.audit'];
@endphp
<aside id="workspace-navigation" class="workspace-sidebar" aria-label="Platform navigation">
    <nav class="workspace-nav">
        @foreach($groups as $heading => $links)
            @php
                $expanded = false;
                foreach ($links as $entry) {
                    if (request()->routeIs(...explode('|', $entry[2]))) {
                        $expanded = true;
                    }
                }
            @endphp
            @if($heading === 'Advanced')
                <details class="workspace-nav-group" @if($expanded) open @endif>
                    <summary>Advanced settings</summary>
            @else
                <section class="workspace-nav-group">
                    <h2>{{ $heading }}</h2>
            @endif
            @foreach($links as $entry)
                @php
                    $navSelected = request()->routeIs(...explode('|', $entry[2]));
                @endphp
                <a href="{{ route($entry[0]) }}" @if($navSelected) class="is-current" aria-current="page" @endif>{{ $entry[1] }}</a>
            @endforeach
            @if($heading === 'Advanced')
                </details>
            @else
                </section>
            @endif
        @endforeach
    </nav>
</aside>
