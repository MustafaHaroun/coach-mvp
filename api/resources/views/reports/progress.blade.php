<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Progress report: {{ $clientName }}</title>
<style>
  @page { margin: 32px 36px; }
  body { font-family: "DejaVu Sans", sans-serif; color: #1c2430; font-size: 11px; line-height: 1.45; }
  h1 { font-size: 22px; margin: 0; }
  h2 { font-size: 14px; margin: 22px 0 8px; color: #1f7a5a; }
  .muted { color: #5e6a7a; }
  .header { border-bottom: 2px solid #1f7a5a; padding-bottom: 10px; margin-bottom: 14px; }
  .brand { color: #1f7a5a; font-weight: bold; font-size: 12px; }
  table { width: 100%; border-collapse: collapse; }
  .stats td { width: 33%; padding: 8px; border: 1px solid #dde2e8; vertical-align: top; }
  .stats .label { color: #5e6a7a; font-size: 10px; }
  .stats .value { font-size: 16px; font-weight: bold; }
  .rows th, .rows td { text-align: left; padding: 5px 6px; border-bottom: 1px solid #dde2e8; }
  .rows th { color: #5e6a7a; font-size: 10px; }
  .note { background: #e3f3ec; padding: 10px 12px; border-radius: 6px; white-space: pre-wrap; }
  .photos td { width: 50%; text-align: center; padding: 4px; vertical-align: top; }
  .photos img { width: 200px; height: 266px; }
  .reply { margin-bottom: 8px; }
  .reply .date { font-weight: bold; }
  .footer { margin-top: 24px; font-size: 9px; color: #5e6a7a; }
  .avoid-break { page-break-inside: avoid; }
</style>
</head>
<body>
  <div class="header">
    <div class="brand">{{ $coachName }}</div>
    <h1>Progress report: {{ $clientName }}</h1>
    <div class="muted">{{ $from->format('j F Y') }} – {{ $to->format('j F Y') }}</div>
  </div>

  @if ($summary)
    <h2>Summary from your coach</h2>
    <div class="note">{{ $summary }}</div>
  @endif

  <h2>At a glance</h2>
  <table class="stats">
    <tr>
      <td><div class="label">Starting weight</div><div class="value">{{ $stats['start'] }}</div></td>
      <td><div class="label">Latest weight</div><div class="value">{{ $stats['end'] }}</div></td>
      <td><div class="label">Change</div><div class="value">{{ $stats['change'] }}</div></td>
    </tr>
    <tr>
      <td><div class="label">Check-ins completed</div><div class="value">{{ $stats['checkIns'] }}</div></td>
      <td><div class="label">Average adherence</div><div class="value">{{ $stats['adherence'] }}</div></td>
      <td>
        <div class="label">Average calories</div>
        <div class="value">{{ $stats['calories'] }}</div>
        @if ($target)<div class="muted">Target {{ number_format($target->calories) }} kcal</div>@endif
      </td>
    </tr>
  </table>
  @if ($target)
    <p class="muted" style="margin-top: 6px;">
      Daily targets: {{ number_format($target->calories) }} kcal · {{ $target->protein_g }} g protein · {{ $target->carbs_g }} g carbs · {{ $target->fat_g }} g fat
    </p>
  @endif

  @if ($chart)
    <div class="avoid-break">
      <h2>Weight trend</h2>
      <img src="{{ $chart }}" style="width: 100%;" alt="Weight trend">
    </div>
  @endif

  @if ($weeks->isNotEmpty())
    <h2>Week by week</h2>
    <table class="rows">
      <tr><th>Check-in</th><th>Weight</th><th>Adherence</th><th>Avg calories (7 days)</th></tr>
      @foreach ($weeks as $week)
        <tr>
          <td>{{ $week['date']->format('j M') }}</td>
          <td>{{ $week['weight'] }}</td>
          <td>{{ $week['adherence'] }}</td>
          <td>{{ $week['calories'] }}</td>
        </tr>
      @endforeach
    </table>
  @endif

  @if ($photos)
    <h2>Progress photos</h2>
    @foreach ($photos['poses'] as $pose => $pair)
      <div class="avoid-break">
        <p><strong>{{ ucfirst($pose) }}</strong></p>
        <table class="photos">
          <tr>
            <td>
              @if ($pair['before'])<img src="{{ $pair['before'] }}" alt="{{ $pose }} before">@else<span class="muted">No photo</span>@endif
              <div class="muted">{{ $photos['beforeDate']->format('j M Y') }}</div>
            </td>
            @if ($photos['afterDate'])
              <td>
                @if ($pair['after'])<img src="{{ $pair['after'] }}" alt="{{ $pose }} after">@else<span class="muted">No photo</span>@endif
                <div class="muted">{{ $photos['afterDate']->format('j M Y') }}</div>
              </td>
            @endif
          </tr>
        </table>
      </div>
    @endforeach
  @endif

  @if ($replies->isNotEmpty())
    <h2>Coach feedback</h2>
    @foreach ($replies as $reply)
      <div class="reply avoid-break">
        <div class="date">{{ $reply['date']->format('j M') }}</div>
        <div style="white-space: pre-wrap;">{{ $reply['text'] }}</div>
      </div>
    @endforeach
  @endif

  <div class="footer">
    Created {{ $createdAt->format('j F Y') }} by {{ $coachName }}. This report is private to you and your coach.
  </div>
</body>
</html>
