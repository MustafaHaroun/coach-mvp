<?php

namespace App\Enums;

enum Sex: string
{
    case Male = 'male';
    case Female = 'female';
    case Other = 'other'; // formula uses the average of the male and female equations
}
