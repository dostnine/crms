<?php

namespace Tests\Feature;

use App\Models\Services;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeleteUnitTest extends TestCase
{
    use DatabaseTransactions;

    private function unit(): Unit
    {
        $service = new Services();
        $service->services_name = 'TEST SERVICE';
        $service->slug = 'test-service';
        $service->save();

        $unit = new Unit();
        $unit->services_id = $service->id;
        $unit->unit_name = 'TEST UNIT';
        $unit->save();

        return $unit;
    }

    private function account(string $type): User
    {
        $user = User::factory()->make();
        $user->account_type = $type;
        $user->id = 0;

        return $user;
    }

    public function test_only_an_admin_can_delete_or_restore_a_unit(): void
    {
        $unit = $this->unit();
        $this->actingAs($this->account('user'));

        $this->post('/services/unit/delete', ['id' => $unit->id])->assertForbidden();
        $this->assertNotSoftDeleted($unit);

        $unit->delete();
        $this->post('/services/unit/restore', ['id' => $unit->id])->assertForbidden();
        $this->assertSoftDeleted($unit);
    }

    public function test_an_admin_deletes_and_restores_a_unit(): void
    {
        $unit = $this->unit();
        $this->actingAs($this->account('admin'));

        $this->post('/services/unit/delete', ['id' => $unit->id])->assertRedirect();
        $this->assertSoftDeleted($unit);
        $this->get('/service_units')->assertOk()->assertInertia(fn ($page) => $page
            ->where('deleted_units', fn ($units) => collect($units)->contains('id', $unit->id)));

        $this->post('/services/unit/restore', ['id' => $unit->id])->assertRedirect();
        $this->assertNotSoftDeleted($unit);
    }

    public function test_the_survey_of_a_deleted_unit_leads_to_the_current_units(): void
    {
        $unit = $this->unit();
        $unit->delete();
        $to = route('service_units_index', ['region_id' => 1, 'service_id' => $unit->services_id]);

        $this->get("/services/csf?region_id=1&service_id={$unit->services_id}&unit_id={$unit->id}")->assertRedirect($to);
        $this->get("/services/csf/unit/sub-units?region_id=1&service_id={$unit->services_id}&unit_id={$unit->id}")->assertRedirect($to);
    }

    public function test_reports_keep_a_deleted_unit_only_when_it_has_feedback(): void
    {
        $unit = $this->unit();
        $unit->delete();
        $listed = fn () => Unit::forReports()->where('services_id', $unit->services_id)->exists();
        $this->assertFalse($listed());

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('c_s_f_forms')->insert([
            'customer_id' => 0, 'region_id' => 0, 'service_id' => $unit->services_id, 'unit_id' => $unit->id, 'client_type' => 'General Public',
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $this->assertTrue($listed());
    }
}
