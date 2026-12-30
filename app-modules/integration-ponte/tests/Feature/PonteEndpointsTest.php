<?php

declare(strict_types=1);

use App\Models\Users\Detail;
use App\Models\Users\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\IntegrationPonte\Http\Middleware\VerifyPonteSignature;
use TresPontosTech\Permissions\Roles;

beforeEach(function (): void {
    $this->withoutMiddleware(VerifyPonteSignature::class);
});

function ponteCustomer(string $email = 'ana@example.com', string $taxId = '52998224725'): User
{
    $user = defaultCompanyUser(['name' => 'Ana Souza', 'email' => $email]);
    // Not recycle($user): the factory also creates a company, which would then be theirs.
    Detail::factory()->create(['user_id' => $user->id, 'tax_id' => $taxId]);

    return $user;
}

function ponteMembership(User $user, string $company, Roles $role, bool $active = true): Company
{
    $company = Company::factory()->create(['name' => $company]);
    $company->employees()->attach($user, ['role' => $role->value, 'active' => $active]);

    return $company;
}

describe('manifest', function (): void {
    it('declares the identifiers and the companies lookup', function (): void {
        $this->getJson('/api/ponte/manifest')
            ->assertOk()
            ->assertJsonPath('identifiers', ['email', 'cpf_prefix'])
            ->assertJsonPath('capabilities.0.name', 'empresas')
            ->assertJsonPath('capabilities.0.level', 'identified');
    });

    it('sends an empty example input as an object, which Ponte requires', function (): void {
        expect($this->getJson('/api/ponte/manifest')->getContent())->toContain('"example_input":{}');
    });
});

describe('resolve', function (): void {
    it('links the person whose e-mail and first CPF digits match', function (string $taxId, string $email): void {
        $user = ponteCustomer(taxId: $taxId);

        $this->postJson('/api/ponte/resolve', ['identifiers' => ['email' => $email, 'cpf_prefix' => '529']])
            ->assertOk()
            ->assertExactJson(['links' => [
                ['external_id' => $user->id, 'label' => 'Ana Souza', 'email' => 'ana@example.com'],
            ]]);
    })->with([
        'CPF saved without the mask' => ['52998224725', 'ana@example.com'],
        'CPF saved with the mask' => ['529.982.247-25', 'ana@example.com'],
        'e-mail typed in capitals and with spaces' => ['52998224725', ' Ana@Example.com '],
    ]);

    it('answers the same empty list whatever did not match', function (array $identifiers): void {
        ponteCustomer();

        $this->postJson('/api/ponte/resolve', ['identifiers' => $identifiers])
            ->assertOk()
            ->assertExactJson(['links' => []]);
    })->with([
        'unknown e-mail' => [['email' => 'nobody@example.com', 'cpf_prefix' => '529']],
        'digits of another CPF' => [['email' => 'ana@example.com', 'cpf_prefix' => '111']],
        'only the e-mail' => [['email' => 'ana@example.com']],
        'only the CPF digits' => [['cpf_prefix' => '529']],
        'fewer digits than agreed' => [['email' => 'ana@example.com', 'cpf_prefix' => '5']],
        'no digits at all' => [['email' => 'ana@example.com', 'cpf_prefix' => '']],
        'values that are not text' => [['email' => ['ana@example.com'], 'cpf_prefix' => 529]],
        'no identifiers' => [[]],
    ]);

    it('does not link an account without a CPF', function (): void {
        defaultCompanyUser(['email' => 'ana@example.com']);

        $this->postJson('/api/ponte/resolve', ['identifiers' => ['email' => 'ana@example.com', 'cpf_prefix' => '529']])
            ->assertExactJson(['links' => []]);
    });

    it('does not link a deleted account', function (): void {
        ponteCustomer()->delete();

        $this->postJson('/api/ponte/resolve', ['identifiers' => ['email' => 'ana@example.com', 'cpf_prefix' => '529']])
            ->assertExactJson(['links' => []]);
    });
});

describe('empresas', function (): void {
    it('lists the companies the person owns or is active in, by name', function (): void {
        $user = ponteCustomer();
        $managed = ponteMembership($user, 'Padaria Sol', Roles::CompanyManager);
        $employer = ponteMembership($user, 'Mercado Lua', Roles::Employee);
        $owned = Company::factory()->for($user, 'owner')->create(['name' => 'Ateliê da Ana']);
        ponteMembership($user, 'Antiga Ltda', Roles::CompanyManager, active: false);
        Company::factory()->create(['name' => 'De outra pessoa']);

        $this->postJson('/api/ponte/capabilities/empresas', ['external_id' => $user->id, 'input' => new stdClass])
            ->assertOk()
            ->assertExactJson(['found' => true, 'result' => ['options' => [
                ['value' => $owned->id, 'label' => 'Ateliê da Ana'],
                ['value' => $employer->id, 'label' => 'Mercado Lua'],
                ['value' => $managed->id, 'label' => 'Padaria Sol'],
            ]]]);
    });

    it('answers an empty list to who only has the shared company', function (): void {
        $this->postJson('/api/ponte/capabilities/empresas', ['external_id' => ponteCustomer()->id])
            ->assertExactJson(['found' => true, 'result' => ['options' => []]]);
    });

    it('cuts a name longer than a label may be', function (): void {
        $user = ponteCustomer();
        ponteMembership($user, str_repeat('ã', 200), Roles::Employee);

        $this->postJson('/api/ponte/capabilities/empresas', ['external_id' => $user->id])
            ->assertJsonPath('result.options.0.label', str_repeat('ã', 120));
    });

    it('finds nobody for an id that is not of a person', function (mixed $externalId): void {
        $this->postJson('/api/ponte/capabilities/empresas', ['external_id' => $externalId])
            ->assertOk()
            ->assertExactJson(['found' => false]);
    })->with([
        'unknown' => fn (): string => (string) Str::uuid(),
        'the invented one of the connection check' => 'ponte-check-0123456789abcdef',
        'missing' => null,
        'not text' => [['x']],
    ]);

    it('never compares an id that is not a uuid with the database', function (): void {
        // Postgres raises an error there. The suite runs on SQLite, which would just find nothing.
        DB::enableQueryLog();

        $this->postJson('/api/ponte/capabilities/empresas', ['external_id' => 'ponte-check-0123456789abcdef']);

        expect(DB::getQueryLog())->toBe([]);
    });
});
