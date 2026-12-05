@php($name = 'answers['.$question->id.']')
<div class="question {{ $question->type === 'conflict' ? 'conflict' : '' }}">
    <div class="row" style="margin-bottom:6px">
        <span class="pill {{ $question->type === 'conflict' ? 'warn' : 'brand' }}">
            {{ ['choose_business' => 'Which business?', 'conflict' => 'Sources disagree', 'missing' => 'Missing info', 'blocked_source' => 'Could not read'][$question->type] ?? $question->type }}
        </span>
    </div>
    <h3>{{ $question->prompt }}</h3>
    @if ($question->help)
        <p class="help">{{ $question->help }}</p>
    @endif
    @error('answers.'.$question->id)
        <div class="flash err">{{ $message }}</div>
    @enderror

    @switch($question->type)
        @case('choose_business')
            @foreach ($question->options['businesses'] ?? [] as $i => $business)
                <label class="option">
                    <input type="radio" name="{{ $name }}[choice]" value="{{ $i }}" @checked(old($name.'.choice') === (string) $i)>
                    <div>
                        <strong>{{ $business['label'] }}</strong>
                        @if ($business['locality'])<div>{{ $business['locality'] }}</div>@endif
                        @if ($business['detail'])<div class="src">{{ $business['detail'] }}</div>@endif
                        <div class="src">
                            Seen on:
                            @foreach (\App\Models\Source::whereIn('id', $business['result_ids'])->get() as $result)
                                <a href="{{ $result->url }}" target="_blank" rel="noopener">{{ $result->host() }}</a>@if (! $loop->last), @endif
                            @endforeach
                        </div>
                        @if ($business['matches_owner'])<div class="src"><span class="pill ok">Matches your details</span> {{ $business['match_reason'] }}</div>@endif
                    </div>
                </label>
            @endforeach
            <label class="option">
                <input type="radio" name="{{ $name }}[choice]" value="none" @checked(old($name.'.choice') === 'none')>
                <div><strong>None of these is mine</strong><div class="src">Build the site only from what I provided.</div></div>
            </label>
            @break

        @case('conflict')
            @php($multi = $question->options['multi'] ?? false)
            @php($recommended = $question->options['recommended'] ?? null)
            @php($isPhone = in_array($question->options['key'] ?? $question->field, ['phone', 'whatsapp'], true))
            <input type="hidden" name="{{ $name }}[mode]" value="pick" data-mode>
            @foreach ($question->options['choices'] ?? [] as $i => $choice)
                <label class="option">
                    <input type="{{ $multi ? 'checkbox' : 'radio' }}" name="{{ $name }}[choices][]" value="{{ $i }}"
                           @checked($recommended === $i || ($multi && $recommended === null))
                           onchange="this.closest('.question').querySelector('[data-mode]').value='pick'">
                    <div>
                        <strong>{{ $isPhone ? app(\App\Services\Research\Normalizer::class)->prettyPhone($choice['value']) : $choice['value'] }}</strong>
                        <div class="src">From: {{ implode(', ', $choice['sources']) }}</div>
                        @if ($recommended === $i)<div class="src"><span class="pill ok">From your own material</span></div>@endif
                    </div>
                </label>
            @endforeach
            <div class="row" style="margin-top:10px">
                <input type="text" name="{{ $name }}[other]" placeholder="Or type the correct value" style="max-width:320px"
                       oninput="const q=this.closest('.question'); q.querySelector('[data-mode]').value = this.value.trim() ? 'other' : 'pick'; if (this.value.trim()) q.querySelectorAll('input[name$=\'[choices][]\']').forEach(i => i.checked = false);">
                <label class="small"><input type="checkbox" onchange="const q=this.closest('.question'); q.querySelector('[data-mode]').value = this.checked ? 'skip' : 'pick';"> Leave it off the website</label>
            </div>
            @break

        @case('missing')
            @foreach ($question->options['inputs'] ?? [] as $input)
                <label class="field">
                    <span>{{ $input['label'] }}</span>
                    @if (! empty($input['textarea']))
                        <textarea name="{{ $name }}[fields][{{ $input['name'] }}]">{{ old($name.'.fields.'.$input['name']) }}</textarea>
                    @else
                        <input type="text" name="{{ $name }}[fields][{{ $input['name'] }}]" value="{{ old($name.'.fields.'.$input['name']) }}">
                    @endif
                </label>
            @endforeach
            <div class="muted small">Leave blank to skip — the website will simply not show this.</div>
            @break

        @case('blocked_source')
            <textarea name="{{ $name }}[text]" placeholder="Paste your bio, timings, address, services… (optional)">{{ old($name.'.text') }}</textarea>
            <div class="muted small">Leave blank to skip. Pasted text is checked like any other source.</div>
            @break
    @endswitch
</div>
