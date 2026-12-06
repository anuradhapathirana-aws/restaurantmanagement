<?php

namespace App\Core\Settings;

enum SettingType: string
{
    case Int = 'int';
    case Decimal = 'decimal';
    case Money = 'money';
    case Bool = 'bool';
    case String = 'string';
    case Enum = 'enum';
    case Time = 'time';
    case List = 'list';
}
