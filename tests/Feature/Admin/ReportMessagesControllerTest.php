<?php

namespace Tests\Feature\Admin;

use App\Models\ReportMessageTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportMessagesControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_root_user_cannot_access_report_messages(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->get(route('admin.report-messages.index'))->assertForbidden();
    }

    public function test_root_sees_the_default_text_when_nothing_is_customized(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $response = $this->actingAs($root)->get(route('admin.report-messages.index'));

        $response->assertOk();
        $response->assertSee('executive_summary.general_status');
        $response->assertSee('Di serie');
    }

    public function test_root_can_customize_a_text_and_it_is_tracked_with_author(): void
    {
        $root = User::factory()->create(['role' => 'root', 'name' => 'Giuseppe']);

        $this->actingAs($root)->put(route('admin.report-messages.update', 'header.subtitle'), [
            'content' => 'Report Mensile Personalizzato',
        ])->assertRedirect();

        $template = ReportMessageTemplate::query()->where('key', 'header.subtitle')->where('locale', 'it')->sole();
        $this->assertSame('Report Mensile Personalizzato', $template->content);
        $this->assertSame($root->id, $template->updated_by);

        $response = $this->actingAs($root)->get(route('admin.report-messages.index'));
        $response->assertSee('Report Mensile Personalizzato');
        $response->assertSee('Giuseppe');
    }

    public function test_root_can_reset_a_customized_text_back_to_the_default(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        ReportMessageTemplate::query()->create([
            'key' => 'header.subtitle',
            'locale' => 'it',
            'content' => 'Testo personalizzato',
            'updated_by' => $root->id,
        ]);

        $this->actingAs($root)->delete(route('admin.report-messages.reset', 'header.subtitle'))->assertRedirect();

        $this->assertDatabaseMissing('report_message_templates', ['key' => 'header.subtitle', 'locale' => 'it']);
    }

    /**
     * "possiamo tornare ai valori di fabbrica" (richiesto esplicitamente):
     * un solo pulsante azzera TUTTE le personalizzazioni, non una riga
     * alla volta.
     */
    public function test_root_can_reset_every_customized_text_at_once(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        ReportMessageTemplate::query()->create(['key' => 'header.subtitle', 'locale' => 'it', 'content' => 'A', 'updated_by' => $root->id]);
        ReportMessageTemplate::query()->create(['key' => 'disclaimer.activity', 'locale' => 'it', 'content' => 'B', 'updated_by' => $root->id]);

        $this->actingAs($root)->delete(route('admin.report-messages.reset-all'))->assertRedirect();

        $this->assertDatabaseCount('report_message_templates', 0);
    }
}
