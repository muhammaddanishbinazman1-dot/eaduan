@if ($auditHistory->isEmpty())
    <p data-complaint-history-content>Tiada rekod perkembangan status.</p>
@else
    <section class="urus-audit-history" data-complaint-history-content>
        <h3>Rekod perkembangan status: ({{ $auditHistory->count() }})</h3>
        <ol>
            @foreach ($auditHistory as $auditEvent)
                <li>
                    <strong>
                        {{ $auditEvent->status_from ?? 'Aduan diterima' }}
                        &rarr;
                        {{ $auditEvent->status_to }}
                    </strong>
                    <div>
                       Diubah pada {{ \Carbon\Carbon::parse($auditEvent->changed_at)->format('d/m/Y H:i') }}
                        oleh
                        {{ $auditEvent->Staff_Name ?? ($auditEvent->status_from === null ? 'Rekod awal' : 'Staf #'.$auditEvent->Staff_ID) }}
                    </div>

                    @if ($auditEvent->scheduled_date_from !== $auditEvent->scheduled_date_to)
                        <div>
                            Tarikh dijadualkan:
                            {{ $auditEvent->scheduled_date_from ? \Carbon\Carbon::parse($auditEvent->scheduled_date_from)->format('d/m/Y') : '—' }}
                            {{ $auditEvent->scheduled_date_to ? \Carbon\Carbon::parse($auditEvent->scheduled_date_to)->format('d/m/Y') : '—' }}
                        </div>
                    @endif

                </li>
            @endforeach
        </ol>
    </section>
@endif
