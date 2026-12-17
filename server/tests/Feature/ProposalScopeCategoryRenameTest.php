<?php

namespace Tests\Feature;

use App\Livewire\ProposalView;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionClass;
use Tests\TestCase;

class ProposalScopeCategoryRenameTest extends TestCase
{
    use RefreshDatabase;

    private function proposal(): Proposal
    {
        $user = User::create(['name' => 'Tester', 'email' => 'tester@example.com', 'password' => bcrypt('secret')]);

        $proposal = Proposal::create([
            'user_id' => $user->id,
            'project_title' => 'Test',
            'proposal_date' => now(),
            'client_name' => 'Pat Reed',
            'client_email' => 'pat@example.com',
            'status' => 'draft',
        ]);

        foreach ([['Sprint 1 — Setup', 'A'], ['Sprint 1 — Setup', 'B'], ['Sprint 2 — Build', 'C'], [null, 'D']] as $i => [$category, $title]) {
            $proposal->scopeItems()->create(['category' => $category, 'title' => $title, 'sort_order' => $i]);
        }

        return $proposal;
    }

    private function proposalView(Proposal $proposal, bool $isAdmin): ProposalView
    {
        $component = (new ReflectionClass(ProposalView::class))->newInstanceWithoutConstructor();
        $component->proposal = $proposal;
        $component->isAdmin = $isAdmin;

        return $component;
    }

    public function test_renaming_a_section_renames_every_item_in_it_and_nothing_else(): void
    {
        $proposal = $this->proposal();

        $this->proposalView($proposal, true)->renameScopeCategory('Sprint 1 — Setup', '  Phase One  ');

        $this->assertSame(
            ['A' => 'Phase One', 'B' => 'Phase One', 'C' => 'Sprint 2 — Build', 'D' => null],
            $proposal->scopeItems()->orderBy('sort_order')->pluck('category', 'title')->all(),
        );
    }

    public function test_the_unnamed_section_can_be_given_a_name(): void
    {
        $proposal = $this->proposal();

        $this->proposalView($proposal, true)->renameScopeCategory('', 'Extras');

        $this->assertSame('Extras', $proposal->scopeItems()->where('title', 'D')->value('category'));
        $this->assertSame(2, $proposal->scopeItems()->where('category', 'Sprint 1 — Setup')->count());
    }

    public function test_blank_names_and_non_admins_change_nothing(): void
    {
        $proposal = $this->proposal();

        $this->proposalView($proposal, true)->renameScopeCategory('Sprint 1 — Setup', '   ');
        $this->proposalView($proposal, false)->renameScopeCategory('Sprint 1 — Setup', 'Hacked');

        $this->assertSame(2, $proposal->scopeItems()->where('category', 'Sprint 1 — Setup')->count());
    }
}
