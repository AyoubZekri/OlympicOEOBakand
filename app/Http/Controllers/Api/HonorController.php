<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Honor;
use App\Models\Individual;
use App\Models\Meeting;
use App\Services\RolePermissions;
use App\Services\Supervisors;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The loyalty and encouragement register (سجلّ الوفاء والتحفيز): a member of the club, or a person or an
 * organisation from outside, what they gave, the appreciation they received, and its day (or its meeting)
 */
class HonorController extends Controller
{
    private const WITH = ['individual:id,first_name,last_name,user_id', 'meeting:id,topic,date'];

    public function index(Request $request)
    {
        $this->allow($request, 'view');
        // A meeting moved since: its honours follow its day
        $honors = Honor::with(self::WITH)->get()->map(fn ($h) => $this->present($h))
            ->sort(fn ($a, $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']])->values();

        return response()->json(['status' => 'success', 'data' => $honors]);
    }

    /** What the form picks from: the members and the meetings */
    public function options(Request $request)
    {
        $this->allow($request, 'view');
        $members = Individual::orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn ($m) => ['id' => $m->id, 'name' => $this->fullName($m)]);
        $meetings = Meeting::orderByDesc('date')->orderByDesc('id')->get(['id', 'topic', 'date'])->map(fn ($m) => $this->meeting($m));

        return response()->json(['status' => 'success', 'data' => ['members' => $members, 'meetings' => $meetings]]);
    }

    public function store(Request $request)
    {
        $this->allow($request, 'add');
        $honor = Honor::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return response()->json(['status' => 'success', 'data' => $this->present($honor->load(self::WITH))], 201);
    }

    public function update(Request $request)
    {
        $this->allow($request, 'edit');
        $request->validate(['id' => 'required|integer|exists:honors,id']);
        $honor = Honor::findOrFail($request->input('id'));
        Supervisors::guardEdit($request->user(), $honor->created_at);
        $honor->update($this->validated($request, $honor));

        return response()->json(['status' => 'success', 'data' => $this->present($honor->fresh(self::WITH))]);
    }

    public function destroy(Request $request)
    {
        $this->allow($request, 'delete');
        $data = $request->validate(['id' => 'required|integer|exists:honors,id']);
        $honor = Honor::findOrFail($data['id']);
        Supervisors::guardEdit($request->user(), $honor->created_at);
        $honor->delete();

        return response()->json(['status' => 'success']);
    }

    /** Several at once; anyone but a supervisor: only those added in the last ten minutes. Answers which are gone */
    public function destroyMany(Request $request)
    {
        $this->allow($request, 'delete');
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer']);
        $honors = Honor::whereIn('id', $data['ids'])->get()->filter(fn (Honor $h) => Supervisors::canEdit($request->user(), $h->created_at));
        Honor::whereIn('id', $honors->pluck('id'))->delete();

        return response()->json(['status' => 'success', 'ids' => $honors->pluck('id')->values()]);
    }

    private function allow(Request $request, string $action): void
    {
        abort_unless(RolePermissions::can($request->user(), 'honors', $action), 403, 'ليست لديك صلاحية');
    }

    private function validated(Request $request, ?Honor $honor = null): array
    {
        // A member deleted since: their line can still be edited, with the name it kept
        $gone = $honor && $honor->is_member && !$honor->individual_id;

        $data = $request->validate([
            'kind' => ['required', Rule::in(Honor::KINDS)],
            'is_member' => 'required|boolean',
            'individual_id' => [Rule::requiredIf(fn () => $request->boolean('is_member') && !$gone), 'nullable', 'integer', 'exists:individuals,id'],
            'name' => [Rule::requiredIf(fn () => !$request->boolean('is_member')), 'nullable', 'string', 'max:255'],
            'contribution' => 'required|string|max:5000',
            'appreciation' => 'required|string|max:255',
            'honored_on' => 'required_without:meeting_id|nullable|date',
            'meeting_id' => 'nullable|integer|exists:department_meetings,id',
        ], [
            'kind.*' => 'اختر وفاء أو تحفيز',
            'is_member.*' => 'اختر من داخل النادي أو من خارجه',
            'individual_id.*' => 'اختر العضو',
            'name.required' => 'اكتب الاسم أو المؤسسة',
            'contribution.required' => 'اكتب ماذا قدّم',
            'appreciation.required' => 'اكتب نوع التقدير',
            'honored_on.*' => 'اختر تاريخ التكريم أو الاجتماع',
            'meeting_id.*' => 'الاجتماع غير موجود',
        ]);

        $inside = $request->boolean('is_member');
        $member = $inside && !empty($data['individual_id']) ? Individual::find($data['individual_id']) : null;
        $meeting = !empty($data['meeting_id']) ? Meeting::find($data['meeting_id']) : null;

        return [
            'kind' => $data['kind'],
            'is_member' => $inside,
            'individual_id' => $member?->id,
            'name' => $member ? $this->fullName($member) : ($inside ? $honor->name : trim($data['name'])),
            'contribution' => trim($data['contribution']),
            'appreciation' => trim($data['appreciation']),
            'honored_on' => substr((string) ($meeting ? $meeting->date : $data['honored_on']), 0, 10),
            'meeting_id' => $meeting?->id,
        ];
    }

    private function fullName(Individual $m): string
    {
        return trim("{$m->first_name} {$m->last_name}");
    }

    private function meeting(Meeting $m): array
    {
        return ['id' => $m->id, 'topic' => $m->topic, 'date' => substr((string) $m->date, 0, 10)];
    }

    private function present(Honor $h): array
    {
        $meeting = $h->meeting ? $this->meeting($h->meeting) : null;

        return [
            'id' => $h->id,
            'kind' => $h->kind,
            'is_member' => $h->is_member,
            'individual_id' => $h->individual_id,
            'name' => $h->individual ? $this->fullName($h->individual) : $h->name,
            // The signed-in user is the one honoured: not alerted of it before its day
            'mine' => (bool) $h->individual?->user_id && $h->individual->user_id == request()->user()?->id,
            'contribution' => $h->contribution,
            'appreciation' => $h->appreciation,
            'date' => $meeting['date'] ?? substr((string) $h->honored_on, 0, 10),
            'meeting' => $meeting,
            'created_at' => $h->created_at?->toDateTimeString(),
            // Anyone but a supervisor: edited or deleted until then only (ms)
            'editable_until' => Supervisors::editableUntil(request()->user(), $h->created_at),
        ];
    }
}
