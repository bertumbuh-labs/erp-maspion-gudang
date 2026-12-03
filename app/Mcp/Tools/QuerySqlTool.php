<?php

namespace App\Mcp\Tools;

use App\Support\Fmt;
use App\Support\ReadonlyQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('query_sql')]
#[IsReadOnly]
#[Description('Menjalankan satu query SELECT pada view vw_* untuk pertanyaan yang tidak tercakup tool lain. Hanya untuk administrator dan super user. Panggil describe_views dulu agar nama view dan kolom benar. Maksimal 200 baris, 5 detik; ringkas dengan GROUP BY dan filter.')]
class QuerySqlTool extends GudangTool
{
    public const PERMISSION = 'mcp.sql';

    /**
     * Tool disembunyikan dari pengguna biasa; handle() tetap memeriksa ulang.
     */
    public function shouldRegister(): bool
    {
        return auth()->user()?->can(self::PERMISSION) === true;
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        if ($request->user()?->can(self::PERMISSION) !== true) {
            return Response::error('query_sql hanya untuk administrator dan super user.');
        }

        $data = $request->validate([
            'sql' => ['required', 'string'],
        ]);

        $result = ReadonlyQuery::run($this->database(), $data['sql']);

        $rows = $result['rows'];
        $count = count($rows);
        $date = Fmt::date($this->asOf());

        return Response::structured([
            'as_of' => $this->asOf()->toDateString(),
            'summary' => $count === 0
                ? "Query tidak menghasilkan baris (data per {$date})."
                : "{$count} baris per {$date}".($result['truncated'] ? ', hasil dipotong' : '').'.',
            'truncated' => $result['truncated'],
            'note' => $result['truncated']
                ? 'Ada baris lain yang tidak tampil (batas '.ReadonlyQuery::MAX_ROWS.'). Tambahkan filter, ORDER BY, atau GROUP BY.'
                : null,
            'rows' => $rows,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'sql' => $schema->string()
                ->description('Satu perintah SELECT (boleh WITH ... SELECT) pada view vw_*, tanpa titik koma di tengah dan maksimal '.ReadonlyQuery::MAX_LENGTH.' karakter. Contoh: SELECT warehouse_code, SUM(stock_good_kg) AS kg FROM vw_stock_current GROUP BY 1.')
                ->required(),
        ];
    }
}
