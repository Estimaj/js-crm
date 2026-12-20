<?php

namespace Tests\Feature\Clients;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DuplicateClientCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    /** @param array<string, mixed> $body */
    private function check(array $body): TestResponse
    {
        return $this->actingAs($this->user)->postJson('/clients/duplicate-check', $body);
    }

    public function test_an_exact_name_of_an_active_client_is_flagged(): void
    {
        Client::factory()->create(['name' => 'Maria Silva']);

        $this->check(['name' => 'Maria Silva'])
            ->assertOk()
            ->assertExactJson(['name' => true, 'phone' => false]);
    }

    public function test_a_name_matches_regardless_of_case_accents_and_repeated_spaces(): void
    {
        Client::factory()->create(['name' => 'João Silva']);

        $this->check(['name' => '  joao   SILVA '])
            ->assertOk()
            ->assertExactJson(['name' => true, 'phone' => false]);
    }

    public function test_a_name_stored_with_its_accents_split_from_their_letters_matches_the_plain_name(): void
    {
        Client::factory()->create(['name' => "Joa\u{0303}o Silva"]);

        $this->check(['name' => 'Joao Silva'])
            ->assertOk()
            ->assertExactJson(['name' => true, 'phone' => false]);
    }

    public function test_a_stray_combining_mark_between_two_spaces_does_not_stop_a_name_match(): void
    {
        Client::factory()->create(['name' => "Maria \u{0301} Silva"]);

        $this->check(['name' => 'Maria Silva'])
            ->assertOk()
            ->assertExactJson(['name' => true, 'phone' => false]);
    }

    public function test_a_name_with_characters_that_cannot_be_mapped_matches_only_the_same_characters(): void
    {
        Client::factory()->create(['name' => '王 Silva']);
        Client::factory()->create(['name' => 'Ana 💅']);

        $this->check(['name' => '张 Silva'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);

        $this->check(['name' => 'Ana 💖'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);

        $this->check(['name' => '王 Silva'])
            ->assertOk()
            ->assertExactJson(['name' => true, 'phone' => false]);
    }

    public function test_a_partial_name_does_not_match(): void
    {
        Client::factory()->create(['name' => 'Ana Maria']);

        $this->check(['name' => 'Ana'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);
    }

    public function test_an_empty_name_is_not_flagged(): void
    {
        Client::factory()->create(['name' => 'Ana Maria']);

        $this->check(['name' => '   '])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);
    }

    public function test_an_archived_client_is_ignored(): void
    {
        Client::factory()->create(['name' => 'Maria Silva', 'phone' => '912345678'])->delete();

        $this->check(['name' => 'Maria Silva', 'phone' => '912345678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);
    }

    public function test_guests_cannot_run_the_check(): void
    {
        Client::factory()->create(['name' => 'Maria Silva']);

        $this->postJson('/clients/duplicate-check', ['name' => 'Maria Silva'])
            ->assertUnauthorized();
    }

    public function test_a_phone_matches_across_spaces_dashes_and_brackets(): void
    {
        Client::factory()->create(['phone' => '912 345 678']);

        $this->check(['phone' => '(912) 345-678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => true]);
    }

    public function test_a_phone_matches_with_an_explicit_plus_351_or_00351_prefix_removed_from_either_side(): void
    {
        Client::factory()->create(['phone' => '+351 912345678']);

        $this->check(['phone' => '00351 912-345-678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => true]);
    }

    public function test_a_00351_prefix_on_the_stored_phone_matches_a_bare_typed_phone(): void
    {
        Client::factory()->create(['phone' => '00351 912345678']);

        $this->check(['phone' => '912-345-678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => true]);
    }

    public function test_a_plus_351_prefix_on_the_typed_phone_matches_a_bare_stored_phone(): void
    {
        Client::factory()->create(['phone' => '912345678']);

        $this->check(['phone' => '+351 912 345 678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => true]);

        $this->check(['phone' => '+351.912345678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => true]);
    }

    public function test_a_bare_351_is_kept_so_the_phone_does_not_match(): void
    {
        Client::factory()->create(['phone' => '912345678']);

        $this->check(['phone' => '351912345678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);
    }

    public function test_a_phone_with_fewer_than_nine_digits_is_not_flagged(): void
    {
        Client::factory()->create(['phone' => '91234567']);
        Client::factory()->create(['phone' => '+351 91234']);

        $this->check(['phone' => '91234567'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);

        $this->check(['phone' => '+351 91234'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);
    }

    public function test_a_phone_keeps_only_its_digits_so_dots_slashes_and_words_do_not_stop_a_match(): void
    {
        Client::factory()->create(['phone' => '912345678']);

        $this->check(['phone' => '912.345.678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => true]);

        $this->check(['phone' => '912/345/678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => true]);

        $this->check(['phone' => '912345678 (casa)'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => true]);
    }

    public function test_a_stored_phone_with_dots_matches_the_bare_typed_phone(): void
    {
        Client::factory()->create(['phone' => '912.345.678']);

        $this->check(['phone' => '912345678'])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => true]);
    }

    public function test_an_empty_phone_is_not_flagged_even_when_a_client_has_none(): void
    {
        Client::factory()->create(['phone' => null]);

        $this->check(['phone' => ''])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);
    }

    public function test_the_client_named_in_exclude_client_id_is_left_out_of_the_check(): void
    {
        $client = Client::factory()->create(['name' => 'Maria Silva', 'phone' => '912345678']);

        $this->check(['name' => 'Maria Silva', 'phone' => '912345678', 'exclude_client_id' => $client->id])
            ->assertOk()
            ->assertExactJson(['name' => false, 'phone' => false]);
    }

    public function test_exclude_client_id_leaves_out_only_that_client(): void
    {
        $excluded = Client::factory()->create(['name' => 'Maria Silva', 'phone' => '912345678']);
        Client::factory()->create(['name' => 'Maria Silva', 'phone' => '961234567']);

        $this->check(['name' => 'Maria Silva', 'phone' => '912345678', 'exclude_client_id' => $excluded->id])
            ->assertOk()
            ->assertExactJson(['name' => true, 'phone' => false]);
    }

    public function test_exclude_client_id_must_be_a_whole_number(): void
    {
        $this->check(['name' => 'Maria Silva', 'exclude_client_id' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['exclude_client_id']);
    }
}
