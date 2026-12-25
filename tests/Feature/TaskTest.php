<?php

namespace Tests\Feature;

use App\Models\Matchs;
use App\Models\Role;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\TaskSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    private function as(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user);
    }

    private function manager(array $tasks = ['view' => true, 'add' => true, 'edit' => true, 'delete' => true]): User
    {
        $role = Role::create(['name' => 'مسير', 'type' => 'partial', 'permissions' => json_encode(['tasks' => $tasks])]);

        return User::factory()->create(['name' => 'المسير', 'role_id' => $role->id]);
    }

    private function task(array $over = []): array
    {
        return $over + ['title' => 'تحضير أوراق المباراة', 'kind' => 'normal', 'nature' => 'internal'];
    }

    public function test_a_task_takes_up_to_1000_characters(): void
    {
        $this->as($this->manager());
        $member = User::factory()->create();
        $long = str_repeat('م', 1000);

        $this->postJson('/api/tasks/create', $this->task(['title' => $long, 'assignee_id' => $member->id]))->assertSuccessful();
        $this->assertDatabaseHas('tasks', ['title' => $long]);
        $this->postJson('/api/tasks/create', $this->task(['title' => $long . 'م', 'assignee_id' => $member->id]))->assertStatus(422)->assertJsonValidationErrors('title');
    }

    public function test_a_task_is_given_followed_and_talked_about(): void
    {
        $this->travelTo(now('Africa/Algiers')->setTime(10, 0)->utc());
        $manager = $this->manager();
        $member = User::factory()->create(['name' => 'ياسين']);

        // Only who has the permission gives tasks; the member and the nature are required
        $this->as($member)->postJson('/api/tasks/create', $this->task(['assignee_id' => $member->id]))->assertForbidden();
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['nature' => 'other', 'assignee_id' => $member->id]))->assertStatus(422);
        $this->as($manager)->postJson('/api/tasks/create', $this->task())->assertStatus(422);
        // A normal task: no appointment fields
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['assignee_id' => $member->id, 'schedule' => 'event']))->assertStatus(422);

        // Urgent and voice notes: no deadline, only what to do, who and its nature
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'urgent', 'assignee_id' => $member->id, 'due_at' => '2026-12-01 12:00']))->assertStatus(422);
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'voice', 'assignee_id' => $member->id, 'due_at' => '2026-12-01 12:00']))->assertStatus(422);
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'voice', 'title' => 'اتصل بالحكم قبل المساء', 'assignee_id' => $member->id]))
            ->assertCreated()->assertJsonPath('data.kind', 'voice')->assertJsonPath('data.due_at', null);
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'urgent', 'assignee_id' => $member->id]))->assertCreated()->assertJsonPath('data.kind', 'urgent');

        // A voice note keeps its recording too; deleted with it
        $audio = $this->as($manager)->post('/api/tasks/create', $this->task([
            'kind' => 'voice', 'title' => 'اتصل بالحكم', 'assignee_id' => $member->id,
            'audio' => \Illuminate\Http\UploadedFile::fake()->create('voice.webm', 20, 'audio/webm'),
        ]), ['Accept' => 'application/json'])->assertCreated()->json('data.audio_url');
        $this->assertStringContainsString('uploads/tasks/voice_', $audio);
        $file = public_path('uploads/tasks/' . basename($audio));
        $this->assertFileExists($file);
        Task::query()->get()->each->delete();
        $this->assertFileDoesNotExist($file);

        $id = $this->as($manager)->postJson('/api/tasks/create', $this->task(['nature' => 'call', 'assignee_id' => $member->id, 'due_at' => now('Africa/Algiers')->format('Y-m-d') . ' 12:00']))
            ->assertCreated()->assertJsonPath('data.status', 'new')->assertJsonPath('data.kind', 'normal')->assertJsonPath('data.overdue', false)->json('data.id');

        // The member sees it (new to them), and cannot change its status
        $this->as($member)->getJson('/api/tasks/mine')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.seen', false)->assertJsonPath('data.0.assignee.name', 'ياسين');
        $this->as($member)->postJson('/api/tasks/status', ['id' => $id, 'status' => 'done'])->assertForbidden();
        $this->as($member)->getJson('/api/tasks')->assertForbidden();

        // The conversation: the member writes, the managers see it unread until they open it
        // Opened: no longer new (only the member it is given to marks it)
        $this->as($manager)->postJson('/api/tasks/seen', ['id' => $id])->assertNotFound();
        $this->as($member)->postJson('/api/tasks/seen', ['id' => $id])->assertOk();
        $this->as($member)->getJson('/api/tasks/mine')->assertJsonPath('data.0.seen', true);
        $this->as($member)->getJson('/api/tasks/messages?id=' . $id)->assertOk();
        $this->travel(1)->minutes();
        $this->as($member)->postJson('/api/tasks/messages/send', ['id' => $id, 'body' => 'اتصلت بهم، ينتظرون الوثائق'])->assertCreated()->assertJsonPath('data.from_assignee', true);
        $this->as($manager)->getJson('/api/tasks')->assertJsonPath('data.0.unread', 1)->assertJsonPath('data.0.last_message.body', 'اتصلت بهم، ينتظرون الوثائق');
        $this->as($manager)->getJson('/api/tasks/messages?id=' . $id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.from_assignee', true);
        $this->as($manager)->getJson('/api/tasks')->assertJsonPath('data.0.unread', 0);

        // Someone else cannot read it
        $this->as(User::factory()->create())->getJson('/api/tasks/messages?id=' . $id)->assertForbidden();

        // The management changes the status: no reason asked; written in the conversation's record, not counted as unread
        $this->travel(1)->minutes();
        $this->as($manager)->postJson('/api/tasks/status', ['id' => $id, 'status' => 'on_hold', 'note' => 'ننتظر الختم'])->assertOk()->assertJsonPath('data.status', 'on_hold');
        $this->as($member)->getJson('/api/tasks/mine')->assertJsonPath('data.0.unread', 0)->assertJsonPath('data.0.last_message.status', 'on_hold');

        // The deadline passes: overdue (not a status), until it is done
        $this->travel(3)->hours();
        $this->as($manager)->getJson('/api/tasks')->assertJsonPath('data.0.overdue', true)->assertJsonPath('data.0.status', 'on_hold');
        $this->as($manager)->postJson('/api/tasks/status', ['id' => $id, 'status' => 'done'])->assertOk()->assertJsonPath('data.overdue', false);

        // Deleted
        $this->as($manager)->postJson('/api/tasks/delete', ['id' => $id])->assertOk();
        $this->assertSame(0, Task::count());

        // Several at once (the selection); a member without the right cannot
        $ids = [
            $this->as($manager)->postJson('/api/tasks/create', $this->task(['assignee_id' => $member->id]))->json('data.id'),
            $this->as($manager)->postJson('/api/tasks/create', $this->task(['assignee_id' => $member->id]))->json('data.id'),
        ];
        $this->as($member)->postJson('/api/tasks/delete-many', ['ids' => $ids])->assertForbidden();
        $this->as($manager)->postJson('/api/tasks/delete-many', ['ids' => $ids])->assertOk()->assertJsonPath('deleted', 2);
        $this->assertSame(0, Task::count());
    }

    public function test_an_appointment_linked_to_an_event_creates_a_task_for_every_new_event(): void
    {
        $manager = $this->manager();
        $member = User::factory()->create();

        // The deadline comes after the alert
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'event', 'event_type' => 'match', 'alert_offset' => -1440, 'due_offset' => -2880]))
            ->assertStatus(422)->assertJsonValidationErrors('due_offset');
        // Two days before: the alert; one day before: the deadline
        $template = $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'event', 'event_type' => 'match', 'alert_offset' => -2880, 'due_offset' => -1440]))
            ->assertCreated()->assertJsonPath('data.status', 'active')->json('data.id');
        $this->as($member)->getJson('/api/tasks/mine')->assertJsonCount(0, 'data');

        $match = Matchs::create(['competition' => 'البطولة', 'opponent' => 'النجم', 'match_date' => '2026-11-10 15:00', 'location' => 'الملعب',
            'coach_id' => \App\Models\Individual::create(['type' => 'staff', 'first_name' => 'مدرب', 'last_name' => 'أول'])->id,
            'admin_id' => $manager->id, 'team_id' => Team::create(['name' => 'أكابر'])->id]);

        $this->as($member)->getJson('/api/tasks/mine')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.alert_at', '2026-11-08 15:00')->assertJsonPath('data.0.due_at', '2026-11-09 15:00')
            ->assertJsonPath('data.0.source', 'match')->assertJsonPath('data.0.event_label', 'مباراة ضد النجم · 2026/11/10 15:00');

        // The match moved: the dates follow
        $match->update(['match_date' => '2026-11-12 18:00']);
        $this->as($member)->getJson('/api/tasks/mine')->assertJsonPath('data.0.due_at', '2026-11-11 18:00');

        // Stopped: a new match creates nothing
        $this->as($manager)->postJson('/api/tasks/templates/toggle', ['id' => $template])->assertJsonPath('data.status', 'paused');
        Matchs::create($match->only(['competition', 'opponent', 'location', 'coach_id', 'admin_id', 'team_id']) + ['match_date' => '2026-11-20 15:00']);
        $this->assertSame(1, Task::where('template_id', $template)->count());
        $this->as($manager)->getJson('/api/tasks/templates')->assertJsonPath('data.0.tasks_count', 1);

        // The match deleted: its task is cancelled, said in the conversation
        $match->delete();
        $task = Task::where('template_id', $template)->first();
        $this->assertSame('cancelled', $task->status);
        $this->assertSame('cancelled', $task->messages()->first()->status);
    }

    public function test_a_birthday_appointment_creates_a_task_for_each_member_when_its_alert_comes(): void
    {
        $manager = $this->manager();
        $member = User::factory()->create();
        // 2026-10-22, 09:00 in Algeria
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-22 09:00', 'Africa/Algiers')->utc());
        \App\Models\Individual::create(['type' => 'player', 'first_name' => 'ياسين', 'last_name' => 'كريم', 'birth_date' => '2008-10-23']);
        \App\Models\Individual::create(['type' => 'player', 'first_name' => 'أحمد', 'last_name' => 'علي', 'birth_date' => '2007-12-15']);
        \App\Models\Individual::create(['type' => 'player', 'first_name' => 'بلا', 'last_name' => 'تاريخ']);

        // The alert a day before the birthday, the deadline on the day at 12:00
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['title' => 'تهنئة العضو', 'kind' => 'scheduled', 'assignee_id' => $member->id,
            'schedule' => 'event', 'event_type' => 'birthday', 'alert_offset' => -1440, 'due_offset' => 720]))->assertCreated();

        // Tomorrow's birthday: its alert time came (today); December's: not yet
        $this->as($member)->getJson('/api/tasks/mine')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.source', 'birthday')
            ->assertJsonPath('data.0.event_label', 'عيد ميلاد ياسين كريم · 2026/10/23')
            ->assertJsonPath('data.0.alert_at', '2026-10-22 00:00')->assertJsonPath('data.0.due_at', '2026-10-23 12:00');

        // Checked again: still one; on 14 December, the second one (the appointment's, besides the automatic ones)
        TaskSchedule::generateDue(true);
        $this->assertSame(1, Task::where('is_template', false)->whereNotNull('template_id')->count());
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 08:00', 'Africa/Algiers')->utc());
        TaskSchedule::generateDue(true);
        $this->assertSame(2, Task::where('is_template', false)->whereNotNull('template_id')->count());
    }

    public function test_a_periodic_appointment_creates_its_task_on_its_day(): void
    {
        $manager = $this->manager();
        $member = User::factory()->create();
        // Thursday 2026-10-22, 09:00 in Algeria
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-22 09:00', 'Africa/Algiers')->utc());

        // weekly: a weekday (1 → 7)
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'periodic', 'repeat' => 'weekly', 'repeat_day' => 8, 'alert_offset' => 480, 'due_offset' => 1080]))
            ->assertStatus(422);
        // Every Thursday: alert at 08:00, deadline at 18:00 — today's task at once
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'periodic', 'repeat' => 'weekly', 'repeat_day' => 4, 'alert_offset' => 480, 'due_offset' => 1080]))
            ->assertCreated();
        $this->as($member)->getJson('/api/tasks/mine')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.alert_at', '2026-10-22 08:00')->assertJsonPath('data.0.due_at', '2026-10-22 18:00')->assertJsonPath('data.0.source', 'periodic');

        // Checked again the same day: still one; a week later: the next one
        TaskSchedule::generateDue(true);
        $this->assertSame(1, Task::where('is_template', false)->count());
        $this->travel(7)->days();
        TaskSchedule::generateDue(true);
        $this->assertSame(2, Task::where('is_template', false)->count());

        // monthly on the 31st: the month's last day when it is shorter (November: the 30th)
        $template = Task::create(['title' => 'تقرير شهري', 'kind' => 'scheduled', 'nature' => 'internal', 'assignee_id' => $member->id, 'is_template' => true,
            'schedule' => 'periodic', 'repeat' => 'monthly', 'repeat_day' => 31, 'alert_offset' => 0, 'due_offset' => 1440, 'status' => 'active']);
        $this->assertTrue(TaskSchedule::isRepeatDay($template, \Illuminate\Support\Carbon::parse('2026-11-30')));
        $this->assertFalse(TaskSchedule::isRepeatDay($template, \Illuminate\Support\Carbon::parse('2026-10-30')));
    }

    public function test_a_one_time_appointment_makes_its_one_task(): void
    {
        $manager = $this->manager();
        $member = User::factory()->create();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-22 09:00', 'Africa/Algiers')->utc());

        // Its date is needed
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'single', 'alert_offset' => -1440, 'due_offset' => 0]))
            ->assertStatus(422)->assertJsonValidationErrors('once_at');

        // On 2026-11-05 at 10:00: alert the day before, deadline at its time — its one task at once
        $id = $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'single',
            'once_at' => '2026-11-05 10:00', 'alert_offset' => -1440, 'due_offset' => 0]))
            ->assertCreated()->assertJsonPath('data.schedule', 'single')->json('data.id');
        $task = Task::where('is_template', false)->sole();
        $this->assertSame('single', $task->source_ref);
        $this->assertSame('2026-11-04 10:00', $task->alert_at->format('Y-m-d H:i'));
        $this->assertSame('2026-11-05 10:00', $task->due_at->format('Y-m-d H:i'));

        // Made a programme: still its one task, under its new kind; checked again: no other
        $this->as($manager)->postJson('/api/tasks/update', $this->task(['id' => $id, 'kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'once',
            'once_at' => '2026-11-05 10:00', 'alert_offset' => -1440, 'due_offset' => 0]))->assertOk();
        TaskSchedule::generateDue(true);
        $this->assertSame('once', Task::where('is_template', false)->sole()->source_ref);
    }

    public function test_a_daily_appointment_creates_a_task_every_day(): void
    {
        $manager = $this->manager();
        $member = User::factory()->create();
        // Thursday 2026-10-22, 09:00 in Algeria
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-22 09:00', 'Africa/Algiers')->utc());

        // Every day: no day to pick; alert at 08:00, deadline at 18:00 — today's task at once
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'periodic', 'repeat' => 'daily', 'alert_offset' => 480, 'due_offset' => 1080]))
            ->assertCreated();
        $this->assertNull(Task::where('is_template', true)->first()->repeat_day);
        $this->as($member)->getJson('/api/tasks/mine')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.alert_at', '2026-10-22 08:00')->assertJsonPath('data.0.due_at', '2026-10-22 18:00');

        // The next day: the next one
        $this->travel(1)->days();
        TaskSchedule::generateDue(true);
        $this->assertSame(2, Task::where('is_template', false)->count());

        // weekly and monthly still need their day
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'periodic', 'repeat' => 'weekly', 'alert_offset' => 480, 'due_offset' => 1080]))
            ->assertStatus(422)->assertJsonValidationErrors('repeat_day');
    }

    public function test_a_periodic_alert_before_its_day_creates_the_task_ahead(): void
    {
        $manager = $this->manager();
        $member = User::factory()->create();
        // Thursday 2026-10-22, 09:00 in Algeria
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-22 09:00', 'Africa/Algiers')->utc());

        // Every Saturday: alert the day before at 20:00 (-4 hours), deadline on the day at 12:00
        $this->as($manager)->postJson('/api/tasks/create', $this->task(['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'periodic', 'repeat' => 'weekly', 'repeat_day' => 6, 'alert_offset' => -240, 'due_offset' => 720]))
            ->assertCreated();
        $this->assertSame(0, Task::where('is_template', false)->count());

        // Friday: Saturday's task is there, with its alert that evening
        $this->travel(1)->days();
        TaskSchedule::generateDue(true);
        $this->as($member)->getJson('/api/tasks/mine')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.alert_at', '2026-10-23 20:00')->assertJsonPath('data.0.due_at', '2026-10-24 12:00');

        // Saturday: still the one task
        $this->travel(1)->days();
        TaskSchedule::generateDue(true);
        $this->assertSame(1, Task::where('is_template', false)->count());
    }

    public function test_editing_a_task_follows_its_kind(): void
    {
        $manager = $this->manager();
        $member = User::factory()->create();

        // A normal task becomes urgent (its deadline goes), and back; never an appointment
        $id = $this->as($manager)->postJson('/api/tasks/create', $this->task(['assignee_id' => $member->id, 'due_at' => '2026-12-01 12:00']))->json('data.id');
        $this->as($manager)->postJson('/api/tasks/update', $this->task(['id' => $id, 'kind' => 'scheduled', 'assignee_id' => $member->id]))->assertStatus(422);
        $this->as($manager)->postJson('/api/tasks/update', $this->task(['id' => $id, 'kind' => 'urgent', 'assignee_id' => $member->id]))
            ->assertOk()->assertJsonPath('data.kind', 'urgent')->assertJsonPath('data.due_at', null);
        $this->as($manager)->postJson('/api/tasks/update', $this->task(['id' => $id, 'kind' => 'normal', 'assignee_id' => $member->id, 'due_at' => '2026-12-02 12:00']))
            ->assertOk()->assertJsonPath('data.kind', 'normal')->assertJsonPath('data.due_at', '2026-12-02 12:00');

        // An appointment's task stays one: its own alert and deadline change (the deadline after the alert)
        $task = Task::create(['title' => 'تحضير الملعب', 'kind' => 'scheduled', 'nature' => 'internal', 'assignee_id' => $member->id, 'created_by' => $manager->id,
            'alert_at' => '2026-12-05 08:00', 'due_at' => '2026-12-05 18:00', 'status' => 'new']);
        $this->as($manager)->postJson('/api/tasks/update', $this->task(['id' => $task->id, 'kind' => 'normal', 'assignee_id' => $member->id]))->assertStatus(422);
        $this->as($manager)->postJson('/api/tasks/update', $this->task(['id' => $task->id, 'kind' => 'scheduled', 'assignee_id' => $member->id, 'alert_at' => '2026-12-05 10:00', 'due_at' => '2026-12-05 09:00']))
            ->assertStatus(422)->assertJsonValidationErrors('due_at');
        $this->as($manager)->postJson('/api/tasks/update', $this->task(['id' => $task->id, 'kind' => 'scheduled', 'assignee_id' => $member->id, 'alert_at' => '2026-12-04 08:00', 'due_at' => '2026-12-06 12:00']))
            ->assertOk()->assertJsonPath('data.alert_at', '2026-12-04 08:00')->assertJsonPath('data.due_at', '2026-12-06 12:00')->assertJsonPath('data.kind', 'scheduled');
    }

    public function test_events_and_birthdays_create_their_own_appointment_task(): void
    {
        $manager = $this->manager();
        // Thursday 2026-10-22, 09:00 in Algeria
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-22 09:00', 'Africa/Algiers')->utc());
        $auto = fn () => collect($this->as($manager)->getJson('/api/tasks')->json('data'))->whereNull('template_id')->keyBy('title');

        // A new match: its task at once — an appointment, outside, alert a day before, deadline the match
        $coach = \App\Models\Individual::create(['type' => 'staff', 'first_name' => 'مدرب', 'last_name' => 'أول', 'birth_date' => '1990-10-23']);
        $match = Matchs::create(['competition' => 'البطولة', 'opponent' => 'النجم', 'match_date' => '2026-11-10 15:00', 'location' => 'الملعب',
            'coach_id' => $coach->id, 'admin_id' => $manager->id, 'team_id' => Team::create(['name' => 'أكابر'])->id]);
        \App\Models\TravelItinerary::create(['destination' => 'وهران', 'departure_time' => '2026-11-09 20:00']);
        \App\Models\Meeting::create(['topic' => 'الميزانية', 'date' => '2026-11-02', 'time' => '10:00', 'location' => 'المقر']);

        $tasks = $auto();
        $this->assertSame(['scheduled', 'external', 'match', '2026-11-09 15:00', '2026-11-10 15:00', 'new', null],
            [$tasks['مباراة ضد النجم']['kind'], $tasks['مباراة ضد النجم']['nature'], $tasks['مباراة ضد النجم']['source'],
                $tasks['مباراة ضد النجم']['alert_at'], $tasks['مباراة ضد النجم']['due_at'], $tasks['مباراة ضد النجم']['status'], $tasks['مباراة ضد النجم']['assignee']]);
        $this->assertSame('2026-11-08 20:00', $tasks['تنقل إلى وهران']['alert_at']);
        // Each one knows its event, to open it
        $this->assertSame(['type' => 'match', 'id' => $match->id], $tasks['مباراة ضد النجم']['event']);
        $this->assertSame('internal', $tasks['اجتماع: الميزانية']['nature']);

        // Tomorrow's birthday: its task, from today (the day before) to the day's end; a far one not yet
        \App\Models\Individual::create(['type' => 'player', 'first_name' => 'لاعب', 'last_name' => 'بعيد', 'birth_date' => '2005-12-30']);
        TaskSchedule::generateDue(true);
        $tasks = $auto();
        $this->assertSame(['call', '2026-10-22 00:00', '2026-10-23 23:59'],
            [$tasks['عيد ميلاد مدرب أول']['nature'], $tasks['عيد ميلاد مدرب أول']['alert_at'], $tasks['عيد ميلاد مدرب أول']['due_at']]);
        $this->assertFalse($tasks->has('عيد ميلاد لاعب بعيد'));
        $this->assertSame(['type' => 'birthday', 'id' => $coach->id], $tasks['عيد ميلاد مدرب أول']['event']);

        // Not on the home page yet (their alert still to come), soonest first; tomorrow's birthday is already there
        $this->assertSame(['اجتماع: الميزانية', 'تنقل إلى وهران', 'مباراة ضد النجم'],
            array_column($this->as($manager)->getJson('/api/tasks/upcoming')->assertOk()->json('data'), 'title'));

        // Checked again: no second task; the match moved: its task follows; deleted: cancelled
        TaskSchedule::generateDue(true);
        $this->assertSame(4, $auto()->count());
        $match->update(['match_date' => '2026-11-12 18:00']);
        $this->assertSame('2026-11-11 18:00', $auto()['مباراة ضد النجم']['alert_at']);
        $match->delete();
        $this->assertSame('cancelled', $auto()['مباراة ضد النجم']['status']);
    }

    public function test_the_home_page_and_the_appointments_have_their_own_permissions(): void
    {
        $member = User::factory()->create();
        $appointment = ['kind' => 'scheduled', 'assignee_id' => $member->id, 'schedule' => 'event', 'event_type' => 'match', 'alert_offset' => -1440, 'due_offset' => 0];

        // A role saved before (tasks only): the new actions follow the old ones
        $old = $this->manager(['view' => true, 'add' => true, 'edit' => false, 'delete' => false]);
        $this->as($old)->getJson('/api/tasks/templates')->assertOk();
        $this->as($old)->getJson('/api/tasks/upcoming')->assertOk();
        $this->as($old)->postJson('/api/tasks/create', $this->task(['kind' => 'voice', 'assignee_id' => $member->id]))->assertCreated();
        $id = $this->as($old)->postJson('/api/tasks/create', $this->task(['assignee_id' => $member->id]))->assertCreated()->json('data.id');
        $this->as($old)->postJson('/api/tasks/status', ['id' => $id, 'status' => 'done'])->assertForbidden();
        $this->as($old)->getJson('/api/tasks/messages?id=' . $id)->assertOk();

        // The home page only: no appointments, no voice notes, no conversation; the status yes
        $role = Role::create(['name' => 'الرئيسية', 'type' => 'partial', 'permissions' => json_encode([
            'tasks' => ['view' => true, 'add' => true, 'voice' => false, 'edit' => false, 'changeStatus' => true, 'chat' => false, 'delete' => false],
            'appointments' => ['view' => false, 'add' => false, 'edit' => false, 'toggle' => false, 'delete' => false],
        ])]);
        $home = User::factory()->create(['role_id' => $role->id]);
        $this->as($home)->getJson('/api/tasks')->assertOk();
        $this->as($home)->getJson('/api/tasks/templates')->assertForbidden();
        $this->as($home)->postJson('/api/tasks/create', $this->task($appointment))->assertForbidden();
        $this->as($home)->postJson('/api/tasks/create', $this->task(['kind' => 'voice', 'assignee_id' => $member->id]))->assertForbidden();
        $this->as($home)->postJson('/api/tasks/status', ['id' => $id, 'status' => 'in_progress'])->assertOk();
        $this->as($home)->getJson('/api/tasks/messages?id=' . $id)->assertForbidden();

        // The appointments only: add, stop / start, not delete; not the home page
        $role = Role::create(['name' => 'المواعيد', 'type' => 'partial', 'permissions' => json_encode([
            'tasks' => ['view' => false],
            'appointments' => ['view' => true, 'viewUpcoming' => false, 'add' => true, 'edit' => false, 'toggle' => true, 'delete' => false],
        ])]);
        $appointments = User::factory()->create(['role_id' => $role->id]);
        $this->as($appointments)->getJson('/api/tasks')->assertForbidden();
        $this->as($appointments)->getJson('/api/tasks/upcoming')->assertForbidden();
        $template = $this->as($appointments)->postJson('/api/tasks/create', $this->task($appointment))->assertCreated()->json('data.id');
        $this->as($appointments)->postJson('/api/tasks/templates/toggle', ['id' => $template])->assertOk();
        $this->as($appointments)->postJson('/api/tasks/delete', ['id' => $template])->assertForbidden();
        $this->as($appointments)->postJson('/api/tasks/create', $this->task(['assignee_id' => $member->id]))->assertForbidden();
    }
}
