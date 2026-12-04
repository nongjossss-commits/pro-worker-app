{{--
    Selection bar → group expenses (EmployeeExpenseController::bulkForm) — 2026-11-27, groups 2026-11-28.
    A table: one row per person, one column per item — tick who pays what (each
    amount can differ per person); ONE shared payment channel or "later";
    proof files per person. Opening an existing group carries on with it.
--}}
@php
    $groupMembers = $group ? collect($people)->where('member', true)->count() : 0;
@endphp
<div x-data="expenseBulk({{ json_encode([
        'menu' => $menu, 'tab' => $tab, 'selected' => $selected,
        'groupId' => $group?->id, 'groupLocked' => $groupLocked,
        'people' => $people, 'lines' => $lines,
        'channel' => $group ? [
            'kind' => $group->isSpecified() ? $group->kind : 'qr',
            'payee_name' => $group->payee_name, 'bank_name' => $group->bank_name,
            'account_number' => $group->account_number, 'note' => $group->note,
        ] : null,
        'channelMode' => $group ? 'keep' : 'later',
        'channelSpecified' => $group ? $group->isSpecified() : false,
        'channelFiles' => $channelFiles,
    ], JSON_UNESCAPED_UNICODE) }})">

    {{-- groups the selected people are already in → carry on --}}
    @if($groups->isNotEmpty())
        <div class="alert alert-warning py-2">
            <div class="fw-bold small mb-1"><i class="bi bi-collection me-1"></i>{{ __('Some selected employees are already in a group — carry on with it, or make a new group below:') }}</div>
            @foreach($groups as $g)
                <div class="d-flex flex-wrap align-items-center gap-2 small py-1 border-top">
                    <span class="fw-bold">{{ __('Group') }} #{{ $g->id }}</span>
                    <span>{{ $g->members_count }} {{ __('people') }} · ฿{{ number_format((float) $g->members_total, 2) }}</span>
                    <span class="text-muted">{{ $g->summary() }} · {{ $g->created_at->format('d/m/Y') }}</span>
                    <button type="button" class="btn btn-sm btn-warning ms-auto py-0" @click="openGroup({{ $g->id }})"><i class="bi bi-folder2-open me-1"></i>{{ __('Open group') }}</button>
                </div>
            @endforeach
        </div>
    @endif

    <div class="alert alert-info py-2 small mb-2">
        @if($group)
            <i class="bi bi-collection-fill me-1"></i><strong>{{ __('Group') }} #{{ $group->id }}</strong> · {{ $groupMembers }} {{ __('people') }} — {{ __('change the items, fill in the payment channel, add proof or people; untick "In group" to take someone out.') }}
        @else
            <i class="bi bi-people-fill me-1"></i>{{ __('Tick for each person which items they pay — amounts can differ per person. Everybody is paid through ONE payment channel (or fill it in later). Proof of work stays per person.') }}
        @endif
    </div>
    <div class="alert alert-secondary py-2 small" x-show="groupLocked" x-cloak><i class="bi bi-lock-fill me-1"></i>{{ __('Part of this group is on an expense claim: those people and the payment channel can no longer be changed.') }}</div>

    {{-- items (columns) --}}
    <label class="form-label small fw-bold mb-1">{{ __('Items (default amount per person)') }}</label>
    <datalist id="xpSuggestBulk">@foreach($suggestions as $s)<option value="{{ $s }}">@endforeach</datalist>
    <template x-for="(l, i) in lines" :key="'l' + i">
        <div class="d-flex gap-2 mb-2 xp-line-row align-items-center">
            <span class="badge bg-warning text-dark" x-text="i + 1"></span>
            <input type="text" class="form-control form-control-sm" list="xpSuggestBulk" x-model="l.description" placeholder="{{ __('e.g. change of employer fee, insurance') }}" maxlength="255">
            <input type="number" class="form-control form-control-sm text-end" x-model="l.amount" step="0.01" min="0" placeholder="0.00">
            <button type="button" class="btn btn-sm btn-outline-danger" @click="removeLine(i)" title="{{ __('Remove') }}"><i class="bi bi-x-lg"></i></button>
        </div>
    </template>
    <button type="button" class="btn btn-sm btn-outline-warning mb-3" @click="addLine()"><i class="bi bi-plus-lg me-1"></i>{{ __('Add item') }}</button>

    {{-- who pays what --}}
    <div class="table-responsive border rounded mb-3" style="max-height: 45vh;">
        <table class="table table-sm align-middle mb-0 small">
            <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                <tr>
                    <th style="min-width: 210px">{{ __('Employee') }}</th>
                    <th class="text-center">{{ __('In group') }}</th>
                    <template x-for="(l, i) in lines" :key="'h' + i">
                        <th class="text-center" style="min-width: 120px">
                            <div class="text-truncate" style="max-width: 150px" x-text="(i + 1) + '. ' + (l.description || '…')"></div>
                            <button type="button" class="btn btn-link btn-sm p-0" @click="tickColumn(i)">{{ __('Tick all / none') }}</button>
                        </th>
                    </template>
                    <th class="text-end">{{ __('Total') }}</th>
                    <th style="min-width: 220px">{{ __('Proof of work') }}</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="p in people" :key="p.id">
                    <tr :class="!p.ok ? 'table-light text-muted' : (!p.in ? 'opacity-50' : '')">
                        <td>
                            <div class="d-flex gap-2 align-items-start">
                                <img :src="p.photo" class="rounded-circle flex-shrink-0 border" style="width:36px;height:36px;object-fit:cover" alt="">
                                <div>
                                    <div class="fw-bold" x-text="p.name"></div>
                                    <div class="text-muted" x-show="p.passport || p.wp"><span x-show="p.passport"><i class="bi bi-passport me-1"></i><span x-text="p.passport"></span></span> <span x-show="p.wp" class="ms-1"><i class="bi bi-briefcase me-1"></i><span x-text="p.wp"></span></span></div>
                                    <div x-show="p.wp_type"><span class="badge bg-body-secondary text-body-secondary border fw-normal" title="{{ __('Work Permit Type') }}"><i class="bi bi-card-list me-1"></i><span x-text="p.wp_type"></span></span></div>
                                    <div class="text-muted" x-text="p.employer + (p.card ? ' · ' + p.card : '')"></div>
                                </div>
                            </div>
                            <div class="text-danger" x-show="!p.ok && !p.locked">{{ __('No open job card here — skipped') }}</div>
                            <div class="text-secondary" x-show="p.locked"><i class="bi bi-lock-fill me-1"></i><span x-text="@js(__('On claim :no', ['no' => ''])) + p.locked"></span></div>
                        </td>
                        <td class="text-center"><input type="checkbox" class="form-check-input" x-model="p.in" :disabled="!p.ok"></td>
                        <template x-for="(l, i) in lines" :key="'c' + p.id + '-' + i">
                            <td class="text-center">
                                <div class="d-flex align-items-center gap-1 justify-content-center">
                                    <input type="checkbox" class="form-check-input mt-0" x-model="p.cells[i].on" :disabled="!p.ok || !p.in">
                                    <input type="number" class="form-control form-control-sm text-end" style="width: 90px" step="0.01" min="0"
                                           x-show="p.cells[i].on" x-model="p.cells[i].amount" :placeholder="l.amount || '0.00'" :disabled="!p.ok || !p.in">
                                </div>
                            </td>
                        </template>
                        <td class="text-end fw-bold" x-text="money(personTotal(p))"></td>
                        <td>
                            <div class="xp-drop p-1" tabindex="0" x-show="p.ok && p.in" @paste="pasteEvidence(p, $event)" @dragover.prevent @drop.prevent="addEvidence(p, $event.dataTransfer.files)">
                                <input type="file" class="form-control form-control-sm mb-1" accept="image/*,application/pdf" multiple @change="addEvidence(p, $event.target.files); $event.target.value = ''">
                                <div class="xp-thumbs">
                                    <template x-for="f in p.files" :key="'o' + f.id">
                                        <div class="xp-thumb" style="width:56px;height:56px" :class="removeFiles.includes(f.id) ? 'is-removed' : ''">
                                            <template x-if="f.image"><img :src="f.url" alt=""></template><span x-show="!f.image" x-text="f.name"></span>
                                            <button type="button" class="xp-x" @click="toggleRemove(f.id)" x-text="removeFiles.includes(f.id) ? '↺' : '×'"></button>
                                        </div>
                                    </template>
                                    <template x-for="(f, k) in p.newFiles" :key="'n' + k">
                                        <div class="xp-thumb" style="width:56px;height:56px"><template x-if="f.url"><img :src="f.url" alt=""></template><span x-show="!f.url" x-text="f.name"></span><button type="button" class="xp-x" @click="p.newFiles.splice(k, 1)">×</button></div>
                                    </template>
                                </div>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <td colspan="2" class="fw-bold"><span x-text="inCount"></span> {{ __('people') }}</td>
                    <template x-for="(l, i) in lines" :key="'f' + i"><td class="text-end" x-text="money(columnTotal(i))"></td></template>
                    <td class="text-end fw-bold text-warning fs-6" x-text="'฿' + money(grand)"></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>

    {{-- one shared payment channel, or later --}}
    <label class="form-label small fw-bold mb-1"><i class="bi bi-qr-code me-1"></i>{{ __('Shared payment channel') }}</label>
    <div class="d-flex flex-wrap gap-3 mb-2 small" x-show="!groupLocked">
        <label x-show="groupId"><input type="radio" class="form-check-input me-1" value="keep" x-model="channelMode">{{ __('Keep as it is') }} <span class="text-muted" x-show="!channelSpecified">({{ __('not specified yet') }})</span></label>
        <label><input type="radio" class="form-check-input me-1" value="set" x-model="channelMode">{{ __('QR / bank account') }}</label>
        <label><input type="radio" class="form-check-input me-1" value="later" x-model="channelMode">{{ __('Not yet — fill in later') }}</label>
    </div>
    <div class="row g-2 mb-3" x-show="channelMode === 'set' && !groupLocked">
        <div class="col-md-3">
            <select class="form-select form-select-sm" x-model="channel.kind">
                <option value="qr">QR Code</option>
                <option value="bank">{{ __('Bank account') }}</option>
                <option value="other">{{ __('Other') }}</option>
            </select>
        </div>
        <div class="col-md-3"><input class="form-control form-control-sm" x-model="channel.payee_name" placeholder="{{ __('Payee name') }}"></div>
        <div class="col-md-3"><input class="form-control form-control-sm" x-model="channel.bank_name" placeholder="{{ __('Bank') }}"></div>
        <div class="col-md-3"><input class="form-control form-control-sm" x-model="channel.account_number" placeholder="{{ __('Account number') }}"></div>
        <div class="col-12"><input class="form-control form-control-sm" x-model="channel.note" placeholder="{{ __('Note (e.g. reference no.)') }}"></div>
        <div class="col-12">
            <div class="xp-drop" tabindex="0" @paste="pasteChannel($event)" @dragover.prevent @drop.prevent="addChannelFiles($event.dataTransfer.files)">
                <div class="small text-muted mb-1">{{ __('QR code / payment file — choose, drop here, or click here and press Ctrl+V') }}</div>
                <input type="file" class="form-control form-control-sm mb-2" accept="image/*,application/pdf" multiple @change="addChannelFiles($event.target.files); $event.target.value = ''">
                <div class="xp-thumbs">
                    <template x-for="f in oldChannelFiles" :key="'oc' + f.index">
                        <div class="xp-thumb" :class="removeChannelFiles.includes(f.index) ? 'is-removed' : ''">
                            <template x-if="f.image"><img :src="f.url" alt=""></template><span x-show="!f.image" x-text="f.name"></span>
                            <button type="button" class="xp-x" @click="toggleChannelFile(f.index)" x-text="removeChannelFiles.includes(f.index) ? '↺' : '×'"></button>
                        </div>
                    </template>
                    <template x-for="(f, i) in channelFiles" :key="'nc' + i">
                        <div class="xp-thumb"><template x-if="f.url"><img :src="f.url" alt=""></template><span x-show="!f.url" x-text="f.name"></span><button type="button" class="xp-x" @click="channelFiles.splice(i, 1)">×</button></div>
                    </template>
                </div>
            </div>
        </div>
    </div>
    <div class="xp-thumbs mb-3" x-show="channelMode === 'keep' && oldChannelFiles.length">
        <template x-for="f in oldChannelFiles" :key="'kc' + f.index">
            <a class="xp-thumb" :href="f.url" target="_blank"><template x-if="f.image"><img :src="f.url" alt=""></template><span x-show="!f.image" x-text="f.name"></span></a>
        </template>
    </div>

    <input class="form-control form-control-sm mb-3" x-model="note" placeholder="{{ __('Note (optional)') }}" maxlength="2000">
    <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
        <span class="small text-muted me-auto"><i class="bi bi-info-circle me-1"></i>{{ __('You can save and carry on later: select any member → Manage selected → Record expenses → Open group.') }}</span>
        @if($group)
            {{-- cancel the whole group: every member not on a claim yet is deleted (2026-12-04) --}}
            <button type="button" class="btn btn-outline-danger" :disabled="saving" @click="window.expenseDeleteGroup({{ $group->id }}, @js(__('Delete group #:id? The expenses of everyone in it are deleted (people already on an expense claim stay as they are).', ['id' => $group->id])))"><i class="bi bi-trash me-1"></i>{{ __('Delete the whole group') }}</button>
        @endif
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="button" class="btn btn-warning" :disabled="saving || !inCount" @click="save()">
            <span x-show="saving" class="spinner-border spinner-border-sm me-1"></span><i class="bi bi-save me-1" x-show="!saving"></i>{{ __('Save group') }} (<span x-text="inCount"></span> {{ __('people') }})
        </button>
    </div>
</div>
