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

    /**
     * check if variable is set and has value, return a default value
     *
     * @param  bool|mixed  $default
     * @return bool|mixed
     */
    public static function issetAndHasValueOrAssignDefault(&$var, $default = false)
    {
        if ((isset($var)) && ($var != '')) {
            return $var;
        }

        return $default;
    }
}
