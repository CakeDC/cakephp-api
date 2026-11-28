<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

class Unrelated
{
    protected $_table = 'items';

    protected function _save()
    {
        return $this->_table;
    }

    public function run()
    {
        return $this->_save();
    }
}

?>
