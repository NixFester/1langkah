@props([
    'assessments' => collect(),
    'value' => '',
    'selectedAssessmentId' => null,
    'assessmentName' => 'assessment_id',
    'rosterName' => 'roster',
    'rows' => 6,
])

@php
    $rosterConfig = [
        'assessments' => $assessments
            ->map(fn ($assessment) => [
                'id' => (int) $assessment->id,
                'title' => $assessment->title,
            ])
            ->values()
            ->all(),
        'validAssessmentIds' => $assessments
            ->map(fn ($assessment) => (int) $assessment->id)
            ->values()
            ->all(),
        'roster' => (string) $value,
        'assessmentId' => (string) old($assessmentName, (string) $selectedAssessmentId),
    ];
@endphp

<div x-data="siapRosterInput(@js($rosterConfig))" x-init="parse()" class="space-y-3">
    <div class="grid gap-4 lg:grid-cols-2">
        <div>
            <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">
                Asesmen <span class="normal-case tracking-normal text-slate-400">(dipakai untuk semua peserta)</span>
            </label>
            <select name="{{ $assessmentName }}" :value="assessmentId" @change="assessmentId = $event.target.value; parse()" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                <option value="">— Belum dipilih —</option>
                @foreach ($assessments as $assessment)
                    <option value="{{ $assessment->id }}" @selected((string) old($assessmentName, (string) $selectedAssessmentId) === (string) $assessment->id)>
                        {{ $assessment->id }}. {{ $assessment->title }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-[11px] text-slate-500">Pilih satu asesmen untuk seluruh peserta. Untuk batch gabungan, tulis saja <code class="rounded bg-slate-100 px-1">Nama | id_asesmen</code>.</p>
        </div>

        <div>
            <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Jumlah Peserta</label>
            <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm">
                <span class="font-bold text-[var(--ink)]" x-text="participants.length">0</span>
                <span class="text-slate-600">peserta terdeteksi</span>
                <span x-show="duplicates > 0" class="ml-1 text-[11px] text-amber-600" x-text="`(${duplicates} nama duplikat dilewati)`"></span>
            </div>
        </div>
    </div>

    <div>
        <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Roster Peserta *</label>
        <textarea name="{{ $rosterName }}" rows="{{ $rows }}" required :value="raw" @input="raw = $event.target.value; parse()"
            placeholder="Budi Santoso&#10;Sari Dewi&#10;1. Andi Pratama  2. Citra Lestari"
            class="w-full rounded-lg border border-slate-200 px-3 py-2 font-mono text-xs">{{ $value }}</textarea>
        <p class="mt-1 text-[11px] text-slate-500">
            Tempel apa adanya dari WhatsApp — pemisah baris baru, koma, atau titik koma sama saja.
            Penomoran otomatis seperti <code class="rounded bg-slate-100 px-1">1.</code>, <code class="rounded bg-slate-100 px-1">2)</code>, dan <code class="rounded bg-slate-100 px-1">-</code> diabaikan.
        </p>
    </div>

    <div x-show="errors.length > 0" class="rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">
        <ul class="list-disc space-y-0.5 pl-4">
            <template x-for="(error, index) in errors" :key="index">
                <li x-text="error"></li>
            </template>
        </ul>
    </div>

    <div x-show="participants.length > 0" class="rounded-lg border border-slate-200 bg-slate-50 p-3">
        <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Pratinjau Roster</p>
        <ol class="mt-2 max-h-64 space-y-1 overflow-y-auto text-xs text-slate-600">
            <template x-for="participant in participants" :key="participant.no">
                <li class="flex items-center gap-2">
                    <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[var(--ink)] text-[10px] font-bold text-white" x-text="participant.no"></span>
                    <span class="font-medium text-[var(--ink)]" x-text="participant.name"></span>
                    <span class="text-[11px] text-slate-400" x-text="participant.assessment"></span>
                </li>
            </template>
        </ol>
    </div>
</div>

@once
    <script>
        if (!window.siapRosterInput) {
            window.siapRosterInput = function (config) {
                return {
                    raw: config.roster || '',
                    assessmentId: config.assessmentId || '',
                    participants: [],
                    errors: [],
                    duplicates: 0,
                    assessmentMap: (config.assessments || []).reduce(function (map, assessment) {
                        map[String(assessment.id)] = assessment.title;
                        return map;
                    }, {}),
                    validAssessmentIds: (config.validAssessmentIds || []).map(function (id) {
                        return String(id);
                    }),

                    parse: function () {
                        var result = window.siapParseRoster(this.raw, this.assessmentId, this.validAssessmentIds);
                        var seen = {};
                        var participants = [];
                        var duplicates = 0;

                        result.items.forEach((item) => {
                            var key = item.name.toLowerCase();
                            if (seen[key]) {
                                duplicates++;
                                return;
                            }
                            seen[key] = true;
                            participants.push({
                                no: participants.length + 1,
                                name: item.name,
                                assessment: item.assessmentId
                                    ? (this.assessmentMap[String(item.assessmentId)] || 'Asesmen #' + item.assessmentId)
                                    : 'asesmen belum dipilih',
                            });
                        });

                        this.participants = participants;
                        this.duplicates = duplicates;
                        this.errors = result.errors;
                    },
                };
            };

            window.siapParseRoster = function (raw, defaultAssessmentId, validAssessmentIds) {
                var items = [];
                var errors = [];
                var knownIds = (validAssessmentIds || []).map(function (id) {
                    return String(id);
                });
                var lines = String(raw || '').split(/\r\n|\r|\n/);

                lines.forEach(function (rawLine, index) {
                    var line = rawLine.trim();
                    if (!line) {
                        return;
                    }

                    var assessmentId = defaultAssessmentId ? parseInt(defaultAssessmentId, 10) : null;

                    if (line.indexOf('|') !== -1) {
                        var parts = line.split('|');
                        var namePart = parts[0].trim();
                        var idPart = (parts[1] || '').trim();

                        if (!/^\d+$/.test(idPart)) {
                            errors.push('Baris ' + (index + 1) + ': ID asesmen setelah tanda `|` harus berupa angka.');
                            return;
                        }

                        assessmentId = parseInt(idPart, 10);
                        line = namePart;

                        if (knownIds.length && knownIds.indexOf(String(assessmentId)) === -1) {
                            errors.push('Baris ' + (index + 1) + ': asesmen #' + assessmentId + ' tidak ditemukan.');
                            return;
                        }
                    }

                    window.siapSplitRosterNames(line).forEach(function (candidate) {
                        var name = window.siapCleanRosterName(candidate);
                        if (name) {
                            items.push({ name: name, assessmentId: assessmentId });
                        }
                    });
                });

                return { items: items, errors: errors };
            };

            window.siapSplitRosterNames = function (line) {
                var chunks = line.split(/\s+(?=\d{1,3}\s*[.)]\s*\S)/);
                var names = [];

                chunks.forEach(function (chunk) {
                    chunk = chunk.trim();
                    if (!chunk) {
                        return;
                    }

                    var segments = chunk.split(/[;,\t]+/).map(function (segment) {
                        return segment.trim();
                    }).filter(function (segment) {
                        return segment.length > 0;
                    });

                    if (!segments.length) {
                        return;
                    }

                    var hasAbbreviation = segments.some(function (segment) {
                        return /[A-Za-z]\.[A-Za-z]/.test(segment);
                    });

                    if (hasAbbreviation) {
                        names.push(chunk);
                        return;
                    }

                    segments.forEach(function (segment) {
                        names.push(segment);
                    });
                });

                return names;
            };

            window.siapCleanRosterName = function (name) {
                return name
                    .trim()
                    .replace(/^(?:\(\d{1,3}\)|\d{1,3}\s*[.)\-–—:]|[-*•·–—])\s*/, '')
                    .replace(/\s+/g, ' ')
                    .replace(/[,\s]+$/, '')
                    .trim();
            };
        }
    </script>
@endonce
