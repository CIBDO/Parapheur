<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Structure;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ParapheurMultipleDocumentTypesTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->agent = User::query()->where('email', 'agent.dsi@dgtcp.local')->firstOrFail();
        Sanctum::actingAs($this->agent);
    }

    public function test_issuing_structure_follows_the_current_user(): void
    {
        $dsi = Structure::query()->where('code', 'DSI')->firstOrFail();
        $dfm = Structure::query()->where('code', 'DFM')->firstOrFail();

        $this->getJson('/api/meta/issuing-structure')
            ->assertOk()
            ->assertJsonPath('structure.id', $dsi->id);

        $this->agent->update(['structure_id' => $dfm->id]);
        app(\App\Services\Organization\OrganizationalContextResolver::class)->forget($this->agent);

        $this->getJson('/api/meta/issuing-structure')
            ->assertOk()
            ->assertJsonPath('structure.id', $dfm->id);

        $this->agent->update(['structure_id' => null]);

        $this->getJson('/api/meta/issuing-structure')
            ->assertOk()
            ->assertJsonPath('structure', null);
    }

    public function test_document_can_have_multiple_types_and_defaults_to_user_structure(): void
    {
        $types = DocumentType::query()->orderBy('sort_order')->take(3)->get();
        $ids = $types->pluck('id')->all();

        $response = $this->postJson('/api/parapheur/documents', [
            'object' => 'Dossier à plusieurs types',
            'document_type_ids' => $ids,
        ])->assertCreated();

        $document = Document::query()->findOrFail($response->json('id'));
        $this->assertSame((int) $ids[0], (int) $document->document_type_id);
        $this->assertSame((int) $this->agent->structure_id, (int) $document->structure_id);
        $this->assertSame(array_map('intval', array_slice($ids, 1)), $document->additionalTypes->pluck('id')->map(fn ($id) => (int) $id)->all());

        $this->getJson("/api/parapheur/documents/{$document->id}")
            ->assertOk()
            ->assertJsonCount(2, 'additional_types');

        $admin = User::query()->where('email', 'admin@dgtcp.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $list = $this->getJson('/api/parapheur/documents?document_type_id='.$ids[2])->assertOk();
        $this->assertContains($document->id, collect($list->json('data'))->pluck('id')->all());

        $this->deleteJson("/api/document-types/{$ids[1]}")->assertStatus(422);
    }

    public function test_empty_or_invalid_multiple_types_are_rejected(): void
    {
        $this->postJson('/api/parapheur/documents', [
            'object' => 'Sans type',
            'document_type_ids' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('document_type_ids');

        $this->postJson('/api/parapheur/documents', [
            'object' => 'Type inconnu',
            'document_type_ids' => [999999],
        ])->assertUnprocessable()->assertJsonValidationErrors('document_type_ids.0');
    }
}
