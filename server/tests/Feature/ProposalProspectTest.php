<?php

namespace Tests\Feature;

use App\Filament\Resources\ProposalResource\Pages\CreateProposal;
use App\Filament\Resources\ProposalResource\Pages\EditProposal;
use App\Filament\Resources\ProposalResource\Pages\ListProposals;
use App\Filament\Resources\ProspectResource\Pages\EditProspect;
use App\Livewire\ProposalView;
use App\Models\Client;
use App\Models\Proposal;
use App\Models\Prospect;
use App\Models\User;
use App\Services\ClaudeService;
use App\Services\ClientProposalBuilder;
use App\Support\EngagementMix;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A proposal can be for a client or for a prospect who is not one yet. */
class ProposalProspectTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');

        $this->admin = User::create(['name' => 'Tester', 'email' => 'tester@example.com', 'password' => bcrypt('secret')]);
        $this->actingAs($this->admin);
    }

    private function prospect(array $attributes = []): Prospect
    {
        return Prospect::create([
            'name' => 'Lee Park',
            'email' => 'lee@harborcafe.test',
            'company' => 'Harbor Cafe',
            'website' => 'https://harborcafe.test/',
            ...$attributes,
        ]);
    }

    private function client(): Client
    {
        return Client::create(['name' => 'Dana Reyes', 'email' => 'dana@northside.test', 'company' => 'Northside HVAC']);
    }

    private function proposalFor(Client|Prospect $recipient): Proposal
    {
        return Proposal::create([
            'user_id' => $this->admin->id,
            'project_title' => 'Website',
            'proposal_date' => now(),
            'status' => 'draft',
            $recipient instanceof Prospect ? 'prospect_id' : 'client_id' => $recipient->id,
            ...Proposal::contactDetailsFrom($recipient),
        ]);
    }

    public function test_the_create_form_assigns_a_prospect_and_fills_their_details(): void
    {
        $prospect = $this->prospect();

        Livewire::test(CreateProposal::class)
            ->assertFormFieldIsVisible('client_id')
            ->assertFormFieldIsHidden('prospect_id')
            ->fillForm(['recipient_type' => 'prospect'])
            ->assertFormFieldIsHidden('client_id')
            ->assertFormFieldIsVisible('prospect_id')
            ->fillForm(['prospect_id' => $prospect->id])
            ->assertFormSet([
                'client_name' => 'Lee Park',
                'client_email' => 'lee@harborcafe.test',
                'client_company' => 'Harbor Cafe',
                'client_domain' => 'harborcafe.test',
            ])
            ->fillForm(['project_title' => 'New site'])
            ->call('create')
            ->assertHasNoFormErrors();

        $proposal = Proposal::sole();
        $this->assertSame($prospect->id, $proposal->prospect_id);
        $this->assertNull($proposal->client_id);
    }

    public function test_the_edit_form_switches_from_client_to_prospect_and_back(): void
    {
        $client = $this->client();
        $prospect = $this->prospect();
        $proposal = $this->proposalFor($client);

        Livewire::test(EditProposal::class, ['record' => $proposal->id])
            ->assertFormSet(['recipient_type' => 'client'])
            ->fillForm(['recipient_type' => 'prospect'])
            ->call('save')
            ->assertHasFormErrors(['prospect_id' => 'required'])
            ->fillForm(['prospect_id' => $prospect->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $proposal->refresh();
        $this->assertSame([null, $prospect->id], [$proposal->client_id, $proposal->prospect_id]);

        Livewire::test(EditProposal::class, ['record' => $proposal->id])
            ->assertFormSet(['recipient_type' => 'prospect', 'prospect_id' => $prospect->id])
            ->fillForm(['recipient_type' => 'client'])
            ->fillForm(['client_id' => $client->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $proposal->refresh();
        $this->assertSame([$client->id, null], [$proposal->client_id, $proposal->prospect_id]);
        $this->assertSame('Dana Reyes', $proposal->client_name);
    }

    public function test_the_generate_modal_asks_for_a_prospect_when_prospect_is_chosen(): void
    {
        Livewire::test(ListProposals::class)
            ->mountAction('generateProposal')
            ->setActionData(['recipient_type' => 'prospect'])
            ->callMountedAction()
            ->assertHasActionErrors(['prospect_id' => 'required'])
            ->assertHasNoActionErrors(['client_id']);
    }

    public function test_the_generator_drafts_for_a_prospect_with_no_contact_name(): void
    {
        $prospect = $this->prospect(['name' => null, 'email' => null]);
        $claude = new class extends ClaudeService
        {
            public function generateClientProposalContent(array $brief, EngagementMix $mix): array
            {
                return ['project_title' => 'Cafe Site', 'introduction' => '', 'cost_notes' => '', 'sprints' => []];
            }
        };

        $proposal = (new ClientProposalBuilder($claude))->build($prospect, EngagementMix::make(1), null, $this->admin->id);

        $this->assertSame($prospect->id, $proposal->prospect_id);
        $this->assertNull($proposal->client_id);
        $this->assertSame('Harbor Cafe', $proposal->client_name);
        $this->assertSame('', $proposal->client_email);
    }

    public function test_converting_a_prospect_moves_their_proposals_to_the_client(): void
    {
        $prospect = $this->prospect();
        $proposal = $this->proposalFor($prospect);

        Livewire::test(EditProspect::class, ['record' => $prospect->id])->callAction('convertToClient');

        $client = Client::sole();
        $proposal->refresh();
        $this->assertSame([$client->id, null], [$proposal->client_id, $proposal->prospect_id]);

        // A form still holding the old prospect id resolves to the client instead.
        $proposal->update(['client_id' => null, 'prospect_id' => $prospect->id]);
        $this->assertSame([$client->id, null], [$proposal->client_id, $proposal->prospect_id]);
    }

    public function test_the_proposal_page_picker_searches_and_assigns_prospects(): void
    {
        $client = $this->client();
        $prospect = $this->prospect();
        $this->prospect(['name' => 'Already Won', 'company' => 'Harbor Won', 'client_id' => $client->id]);
        $proposal = $this->proposalFor($client);

        $page = Livewire::test(ProposalView::class, ['uuid' => $proposal->uuid]);

        $found = $page->instance()->searchProspects('harbor');
        $this->assertSame([$prospect->id], array_column($found, 'id'));

        $page->call('assignProspect', $prospect->id)->assertSet('editingClientId', null);
        $proposal->refresh();
        $this->assertSame([null, $prospect->id], [$proposal->client_id, $proposal->prospect_id]);
        $this->assertSame('Lee Park', $proposal->client_name);

        $page->set('editingClientId', $client->id);
        $proposal->refresh();
        $this->assertSame([$client->id, null], [$proposal->client_id, $proposal->prospect_id]);
    }

    public function test_visitors_cannot_list_or_assign_prospects(): void
    {
        $client = $this->client();
        $prospect = $this->prospect();
        $proposal = $this->proposalFor($client);
        auth()->logout();

        $page = Livewire::test(ProposalView::class, ['uuid' => $proposal->uuid]);
        $page->set('isAdmin', true);

        $this->assertSame([], $page->instance()->searchProspects());
        $page->call('assignProspect', $prospect->id);
        $this->assertSame($client->id, $proposal->refresh()->client_id);
    }

    public function test_the_list_marks_prospect_proposals(): void
    {
        $this->proposalFor($this->prospect());

        Livewire::test(ListProposals::class)->assertSee('Harbor Cafe · Prospect');
    }
}
