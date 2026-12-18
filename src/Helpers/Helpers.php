<?php

namespace Wearepixel\Cart\Helpers;

class Helpers
{
    /**
     * Check if array is multi dimensional array
     * This will only check if the first element of the array is an array
     */
    public static function isMultiArray(array $array, bool $recursive = false): bool
    {
        if ($recursive) {
            return (count($array) == count($array, COUNT_RECURSIVE)) ? false : true;
        } else {
            foreach ($array as $k => $v) {
                if (is_array($v)) {
                    return true;
                } else {
                    return false;
                }
            }
        }

        return false;
    }
}
