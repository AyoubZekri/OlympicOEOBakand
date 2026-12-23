<?php

namespace Tests\Feature;

use App\Models\Honor;
use App\Models\Individual;
use App\Models\Meeting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class HonorTest extends TestCase
{
    use RefreshDatabase;

    private function as(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user);
    }

    private function manager(array $honors): User
    {
        $role = Role::create(['name' => 'مسير', 'type' => 'partial', 'permissions' => json_encode(['honors' => $honors])]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function all(): User
    {
        return $this->manager(['view' => true, 'add' => true, 'edit' => true, 'delete' => true]);
    }

    private const OUTSIDE = [
        'kind' => 'loyalty', 'is_member' => false, 'name' => ' مؤسسة النور ', 'contribution' => 'عتاد رياضي',
        'appreciation' => 'درع', 'honored_on' => '2026-12-20',
    ];

    public function test_a_member_or_someone_from_outside_is_honoured(): void
    {
        $user = $this->all();
        $member = Individual::create(['type' => 'player', 'first_name' => 'سمير', 'last_name' => 'بلقاسم']);

        $this->as($user)->postJson('/api/honors/create', [])->assertStatus(422)
            ->assertJsonValidationErrors(['kind', 'is_member', 'contribution', 'appreciation', 'honored_on']);
        $this->as($user)->postJson('/api/honors/create', ['name' => ''] + self::OUTSIDE)->assertStatus(422)->assertJsonValidationErrors('name');
        $this->as($user)->postJson('/api/honors/create', ['is_member' => true] + self::OUTSIDE)->assertStatus(422)->assertJsonValidationErrors('individual_id');
        $this->as($user)->postJson('/api/honors/create', ['kind' => 'x'] + self::OUTSIDE)->assertStatus(422)->assertJsonValidationErrors('kind');

        $this->as($user)->postJson('/api/honors/create', self::OUTSIDE)->assertCreated()
            ->assertJsonPath('data.name', 'مؤسسة النور')->assertJsonPath('data.is_member', false)->assertJsonPath('data.date', '2026-12-20');

        $id = $this->as($user)->postJson('/api/honors/create', ['is_member' => true, 'individual_id' => $member->id, 'kind' => 'motivation', 'honored_on' => '2026-12-21'] + self::OUTSIDE)
            ->assertCreated()->assertJsonPath('data.name', 'سمير بلقاسم')->json('data.id');

        // The latest first; the name stays when the member is deleted, and the line can still be edited
        $this->as($user)->getJson('/api/honors')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $id);
        $member->delete();
        $this->as($user)->postJson('/api/honors/update', ['id' => $id, 'is_member' => true, 'individual_id' => null, 'appreciation' => 'شهادة'] + self::OUTSIDE)
            ->assertOk()->assertJsonPath('data.name', 'سمير بلقاسم')->assertJsonPath('data.appreciation', 'شهادة')->assertJsonPath('data.is_member', true);

        $this->as($user)->postJson('/api/honors/delete', ['id' => $id])->assertOk();
        $this->assertSame(1, Honor::count());
    }

    public function test_an_honour_in_a_meeting_has_the_meetings_day(): void
    {
        $user = $this->all();
        $meeting = Meeting::create(['topic' => 'الجمعية العامة', 'date' => '2026-12-10', 'time' => '10:00', 'location' => 'المقر']);

        $this->as($user)->getJson('/api/honors/options')->assertOk()->assertJsonPath('data.meetings.0.topic', 'الجمعية العامة');
        $id = $this->as($user)->postJson('/api/honors/create', ['honored_on' => null, 'meeting_id' => $meeting->id] + self::OUTSIDE)
            ->assertCreated()->assertJsonPath('data.date', '2026-12-10')->assertJsonPath('data.meeting.id', $meeting->id)->json('data.id');

        // Moved: the honour follows it
        $meeting->update(['date' => '2026-12-12']);
        $this->as($user)->getJson('/api/honors')->assertJsonPath('data.0.date', '2026-12-12');

        // Deleted (through the meetings page's own request): the honour stays, on its last day
        $this->as($user)->deleteJson("/api/meetings/{$meeting->id}")->assertNoContent();
        $this->as($user)->getJson('/api/honors')->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.meeting', null)->assertJsonPath('data.0.date', '2026-12-12');
    }

    public function test_several_are_deleted_at_once_the_late_ones_stay(): void
    {
        $user = $this->all();
        $add = fn () => $this->as($user)->postJson('/api/honors/create', self::OUTSIDE)->assertCreated()->json('data.id');
        $late = $add();
        $this->travel(11)->minutes();
        [$a, $b, $kept] = [$add(), $add(), $add()];

        $this->as($user)->postJson('/api/honors/delete-many', ['ids' => []])->assertStatus(422);
        $this->as($this->manager(['view' => true, 'edit' => true]))->postJson('/api/honors/delete-many', ['ids' => [$a, $b]])->assertForbidden();
        $this->assertSame(4, Honor::count());

        $this->as($user)->postJson('/api/honors/delete-many', ['ids' => [$late, $a, $b]])->assertOk()->assertJsonPath('ids', [$a, $b]);
        $this->assertSame([$late, $kept], Honor::orderBy('id')->pluck('id')->all());
    }

    public function test_each_action_needs_its_permission_and_editing_closes_after_ten_minutes(): void
    {
        $editor = $this->all();
        $id = $this->as($editor)->postJson('/api/honors/create', self::OUTSIDE)->assertCreated()->json('data.id');

        $this->as(User::factory()->create())->getJson('/api/honors')->assertForbidden();
        $viewer = $this->manager(['view' => true]);
        $this->as($viewer)->getJson('/api/honors')->assertOk();
        $this->as($viewer)->postJson('/api/honors/create', self::OUTSIDE)->assertForbidden();
        $this->as($viewer)->postJson('/api/honors/update', ['id' => $id] + self::OUTSIDE)->assertForbidden();
        $this->as($viewer)->postJson('/api/honors/delete', ['id' => $id])->assertForbidden();

        $this->travel(11)->minutes();
        $this->as($editor)->postJson('/api/honors/update', ['id' => $id] + self::OUTSIDE)->assertForbidden();
        $this->as($editor)->postJson('/api/honors/delete', ['id' => $id])->assertForbidden();
    }
}
