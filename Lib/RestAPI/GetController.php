<?php
/*
 * MikoPBX - free phone system for small business
 * Copyright © 2017-2026 Alexey Portnov and Nikolay Beketov
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with this program.
 * If not, see <https://www.gnu.org/licenses/>.
 */

namespace Modules\ModuleTelfinPbx\Lib\RestAPI;

use MikoPBX\PBXCoreREST\Controllers\BaseController;
use Modules\ModuleTelfinPbx\Lib\CdrXmlBuilder;
use Modules\ModuleTelfinPbx\Models\CallHistory;

class GetController extends BaseController
{
    /**
     * Максимальное число строк за один запрос.
     */
    public const MAX_LIMIT = 5000;

    /**
     * Последовательная выгрузка импортированной истории звонков Телфин в XML (для 1С).
     *
     * curl 'http://127.0.0.1/pbxcore/telfin-pbx/cdr?offset=0&limit=450'
     *
     * Строки отдаются по возрастанию id (id > offset). Заголовок X-MAX-OFFSET — новый offset
     * для следующего запроса. Изменённые звонки (например, с догруженной записью) модуль
     * пересоздаёт с новым id, поэтому они придут в 1С повторно с тем же call_id.
     */
    public function getDataAction(): void
    {
        $offset = max(0, (int)$this->request->get('offset'));
        $limit = (int)$this->request->get('limit');
        if ($limit <= 0 || $limit > self::MAX_LIMIT) {
            $limit = self::MAX_LIMIT;
        }

        try {
            $rows = CallHistory::find([
                'id>:id:',
                'bind' => ['id' => $offset],
                'order' => 'id',
                'limit' => $limit,
            ])->toArray();
        } catch (\Throwable $e) {
            $rows = [];
            $this->response->setHeader('X-STATE', 'FAIL-DB');
        }

        [$xml, $maxId] = CdrXmlBuilder::build($rows);

        $this->response->setContentType('application/xml', 'UTF-8');
        $this->response->setContent($xml);
        $this->response->setHeader('X-MIN-OFFSET', (string)$offset);
        $this->response->setHeader('X-MAX-OFFSET', (string)max($maxId, $offset));
        $this->response->sendRaw();
    }
}
