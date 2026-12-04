<?php


namespace SwitcherCore\Modules\Dlink\SfpDiag;

use SnmpWrapper\Oid;
use SwitcherCore\Modules\Dlink\SwitchesPortAbstractModule;
use SwitcherCore\Modules\Helper;


// DDM из таблицы rlPhyTest (RADLAN): индекс <ifIndex>.<тип теста>
class DGS3100Parser extends SwitchesPortAbstractModule
{
    // тип теста => [поле, делитель до °C/V/mA/dBm]
    const TESTS = [
        5 => ['temp', 1],
        6 => ['vcc', 1000000],
        7 => ['tx_bias', 1000],
        8 => ['tx_power', 1000],
        9 => ['rx_power', 1000],
    ];

    protected $formatedResponse = [];

    function parse($filter = [])
    {
        return $this->formatedResponse;
    }

    function getPretty()
    {
        return $this->parse();
    }

    function getPrettyFiltered($filter = [])
    {
        return $this->parse($filter);
    }

    public function run($filter = [])
    {
        Helper::prepareFilter($filter);
        $this->response = $this->formatResponse($this->snmp->walk([
            Oid::init($this->oids->getOidByName('rlPhyTest.result')->getOid()),
        ]));
        $interface = $filter['interface'] ? $this->parseInterface($filter['interface']) : null;

        $results = [];
        foreach ($this->getResponseByName('rlPhyTest.result')->fetchAll() as $d) {
            $type = Helper::getIndexByOid($d->getOid());
            $port = Helper::getIndexByOid($d->getOid(), 1);
            if (!isset(self::TESTS[$type])) continue;
            if ($interface && $interface['id'] != $port) continue;
            if (!isset($results[$port])) {
                $results[$port] = [
                    'interface' => $this->parseInterface($port),
                    'temp' => null,
                    'vcc' => null,
                    'rx_power' => null,
                    'tx_power' => null,
                    'tx_bias' => null,
                ];
            }
            list($key, $divider) = self::TESTS[$type];
            $results[$port][$key] = round($d->getValue() / $divider, 2);
        }
        ksort($results);
        $this->formatedResponse = array_values($results);
        return $this;
    }
}
