<?php


namespace SwitcherCore\Modules\Dlink\System;


use SnmpWrapper\Oid;
use SwitcherCore\Modules\Dlink\SwitchesPortAbstractModule;

// DLINKSW-ENTITY-EXT-MIB: берем первый юнит/CPU, память — первая строка (dram)
class DlinkSwSystemResources extends SwitchesPortAbstractModule
{
    function getPrettyFiltered($filter = [])
    {
        $response = [
            'cpu' => null,
            'memory' => null,
            'disk' => null,
            'interfaces' => null,
            'cards' => null,
        ];
        if (!$filter['load_only'] || str_contains($filter['load_only'], 'cpu')) {
            $response['cpu'] = [
                'util' => $this->getResponseByName('dlinksw.cpu.util1min')->fetchAll()[0]->getValue(),
                '_util5sec' => $this->getResponseByName('dlinksw.cpu.util5sec')->fetchAll()[0]->getValue(),
                '_util1min' => $this->getResponseByName('dlinksw.cpu.util1min')->fetchAll()[0]->getValue(),
                '_util5min' => $this->getResponseByName('dlinksw.cpu.util5min')->fetchAll()[0]->getValue(),
            ];
        }
        if (!$filter['load_only'] || str_contains($filter['load_only'], 'memory')) {
            $total = $this->getResponseByName('dlinksw.memory.total')->fetchAll()[0]->getValue();
            $used = $this->getResponseByName('dlinksw.memory.used')->fetchAll()[0]->getValue();
            $response['memory'] = [
                'util' => $total ? round($used / $total * 100, 2) : null,
                '_total_kb' => $total,
                '_used_kb' => $used,
            ];
        }
        return $response;
    }

    function getRaw()
    {
        return $this->response;
    }

    function getPretty()
    {
        return $this->response;
    }

    public function run($filter = [])
    {
        $oids = [];
        if (!$filter['load_only'] || str_contains($filter['load_only'], 'cpu')) {
            foreach (['util5sec', 'util1min', 'util5min'] as $name) {
                $oids[] = Oid::init($this->oids->getOidByName("dlinksw.cpu.{$name}")->getOid());
            }
        }
        if (!$filter['load_only'] || str_contains($filter['load_only'], 'memory')) {
            $oids[] = Oid::init($this->oids->getOidByName('dlinksw.memory.total')->getOid());
            $oids[] = Oid::init($this->oids->getOidByName('dlinksw.memory.used')->getOid());
        }
        $this->response = $this->formatResponse($oids ? $this->snmp->walk($oids) : []);
        return $this;
    }
}
