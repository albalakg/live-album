<x-mail.layout :subject="$mail_subject" :preheader="($count ?? 0) . ' משימות לטיפול'" label="משימות" reason="קיבלתם את המייל הזה כי יש משימות פתוחות שקרובות למועד או באיחור.">
<x-slot:hero><x-mail.hero kicker="משימות לאירוע" title="יש מה לסמן היום" glyph="">{{ $event_name ?? '' }}</x-mail.hero></x-slot:hero>
<x-mail.greeting :name="$first_name ?? ''" />
<x-mail.stats :items="[[number_format((int) ($count ?? 0)), 'משימות', ''], [number_format((int) ($late_count ?? 0)), 'באיחור', 't-warn']]" />
@foreach (($tasks ?? []) as $t)
  <x-mail.p>
    <b>{{ $t['title'] ?? '' }}</b>
    · {{ ($t['is_late'] ?? false) ? 'באיחור' : 'מועד' }}
    {{ $t['due_date'] ?? '' }}
  </x-mail.p>
@endforeach
<x-mail.button :href="$tasks_url" label="למשימות האירוע" />
</x-mail.layout>
