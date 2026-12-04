<?php


namespace SwitcherCore\Modules\Dlink\SfpDiag;

use SnmpWrapper\Oid;
use SwitcherCore\Modules\Dlink\SwitchesPortAbstractModule;
use SwitcherCore\Modules\Helper;


// DLINKSW-DDM-MIB (171.14.72): в таблице только порты с SFP, поддерживающим DDM
class DlinkSwDdmParser extends SwitchesPortAbstractModule
{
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
            Oid::init($this->oids->getOidByName('dlinksw.ddm.temp')->getOid()),
            Oid::init($this->oids->getOidByName('dlinksw.ddm.voltage')->getOid()),
            Oid::init($this->oids->getOidByName('dlinksw.ddm.bias')->getOid()),
            Oid::init($this->oids->getOidByName('dlinksw.ddm.txPower')->getOid()),
            Oid::init($this->oids->getOidByName('dlinksw.ddm.rxPower')->getOid()),
        ]));
        $interface = $filter['interface'] ? $this->parseInterface($filter['interface']) : null;

        $results = [];
        foreach ($this->getResponseByName('dlinksw.ddm.temp')->fetchAll() as $d) {
            $port = Helper::getIndexByOid($d->getOid());
            if ($interface && $interface['id'] != $port) continue;
            $results[$port] = [
                'interface' => $this->parseInterface($port),
                'temp' => round($d->getValue() / 1000, 2),
                'vcc' => null,
                'rx_power' => null,
                'tx_power' => null,
                'tx_bias' => null,
            ];
        }
        $this->fill($results, 'vcc', 'dlinksw.ddm.voltage', function ($v) { return round($v / 100, 2); });
        $this->fill($results, 'tx_bias', 'dlinksw.ddm.bias', function ($v) { return (float)$v; });
        $this->fill($results, 'tx_power', 'dlinksw.ddm.txPower', [$this, 'toDbm']);
        $this->fill($results, 'rx_power', 'dlinksw.ddm.rxPower', [$this, 'toDbm']);

        ksort($results);
        $this->formatedResponse = array_values($results);
        return $this;
    }

    protected function fill(&$results, $key, $oidName, $convert)
    {
        foreach ($this->getResponseByName($oidName)->fetchAll() as $d) {
            $port = Helper::getIndexByOid($d->getOid());
            if (!isset($results[$port])) continue;
            $results[$port][$key] = $convert($d->getValue());
        }
    }

    // 0.1 µW -> dBm; 0 — нет сигнала, log10 не определен
    protected function toDbm($value)
    {
        return $value > 0 ? round(10 * log10($value / 10000), 2) : null;
    }
}
