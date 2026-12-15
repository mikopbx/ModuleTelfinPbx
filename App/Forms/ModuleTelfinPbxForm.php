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

namespace Modules\ModuleTelfinPbx\App\Forms;

use Phalcon\Forms\Element\Hidden;
use Phalcon\Forms\Element\Text;
use Phalcon\Forms\Element\TextArea;
use Phalcon\Forms\Form;

class ModuleTelfinPbxForm extends Form
{
    public function initialize($entity = null, $options = null): void
    {
        $this->add(new Hidden('id', ['value' => $entity->id]));
        $this->add(new Text('apiHost', ['placeholder' => 'apiproxy.telphin.ru']));
        $this->add(new Text('appId', ['autocomplete' => 'off']));
        // Text, а не Password: Phalcon Password не подставляет значение из сущности,
        // и сохранение формы затёрло бы секрет пустой строкой.
        $this->add(new Text('appSecret', ['autocomplete' => 'off', 'class' => 'masked-secret']));
        $this->add(new Text('gap'));
        $this->add(new Text('initialDays', ['placeholder' => '∞']));
        $this->add(new TextArea('excludedNumbers', [
            'rows' => 4,
            'value' => (string)$entity->excludedNumbers,
            'placeholder' => "600\n+7 495 123-45-67",
        ]));
        // Чекбокс downloadRecordings рендерится в Volt вручную (Phalcon Check
        // ненадёжно выставляет checked из сущности).
    }
}
