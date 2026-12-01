<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint\Console\Commands;

use App\Support\Leads\LeadAttribution;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use TresPontosTech\IntegrationClint\ClintClient;

/**
 * O Clint descarta em silêncio um campo que não existe na conta, então um mapeamento errado
 * não dá erro: o dado só some. Este comando compara o mapeamento com os campos reais de
 * contato (GET /v1/account/fields) e falha quando falta algum.
 */
class CheckClintFields extends Command
{
    protected $signature = 'clint:check-fields';

    protected $description = 'Confere se os campos de contato mapeados para o lead existem na conta do Clint';

    public function handle(ClintClient $client): int
    {
        if (! $client->isConfigured()) {
            $this->components->error('O Clint não está configurado (CLINT_API_TOKEN, CLINT_ORIGIN_ID e CLINT_STAGE_ID).');

            return self::FAILURE;
        }

        try {
            $fields = $client->request()->get('/v1/account/fields')->throw()->json('data.fields.CONTACT', []);
        } catch (RequestException $requestException) {
            $this->components->error('Não consegui listar os campos do Clint: HTTP ' . $requestException->response->status() . '.');

            return self::FAILURE;
        }

        $existing = array_keys(array_filter(is_array($fields) ? $fields : [], is_array(...)));

        $expected = [
            ...array_map(fn (string $key): array => [$key, 'campanha'], LeadAttribution::PARAMETERS),
            ...collect(config()->array('clint.contact_fields'))
                ->map(fn (string $slug, string $answer): array => [$slug, $answer])
                ->values()
                ->all(),
        ];

        $missing = array_values(array_filter($expected, fn (array $field): bool => ! in_array($field[0], $existing, true)));

        if ($missing === []) {
            $this->components->info('Todos os ' . count($expected) . ' campos mapeados existem na conta.');

            return self::SUCCESS;
        }

        $this->components->error(count($missing) . ' campo(s) mapeado(s) não existem como campo de contato no Clint e seriam descartados:');
        $this->table(['Chave (slug)', 'Origem do dado'], $missing);

        return self::FAILURE;
    }
}
