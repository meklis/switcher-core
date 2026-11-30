<?php


namespace SwitcherCore\Modules\BDcom;


use Exception;
use SnmpWrapper\Oid;
use SnmpWrapper\Response\PoollerResponse;
use SnmpWrapper\Response\SnmpResponse;
use SwitcherCore\Modules\AbstractModule;
use SwitcherCore\Modules\Helper;
use SwitcherCore\Switcher\Objects\WrappedResponse;

class BandwidthInfo extends BDcomAbstractModule
{
    /**
     * @var WrappedResponse[]
     */
    protected $response = null ;
    function getRaw()
    {
        return $this->response;
    }

    function getPrettyFiltered($filter = [], $fromCache = false)
    {
        return $this->getPretty();
    }

    function getPretty()
    {
        $ifaces = [];
        $map = [
            'ont.bandwidthRxPIR' => ['_pir', 'rx'], 'ont.bandwidthTxPIR' => ['_pir', 'tx'],
            'ont.bandwidthRxCIR' => ['_cir', 'rx'], 'ont.bandwidthTxCIR' => ['_cir', 'tx'],
            'ont.bandwidthRxFIR' => ['_fir', 'rx'], 'ont.bandwidthTxFIR' => ['_fir', 'tx'],
        ];
        foreach ($map as $oidName => list($field, $direction)) {
            if (!isset($this->response[$oidName])) continue;
            $data = $this->getResponseByName($oidName);
            if ($data->error()) continue;
            foreach ($data->fetchAll() as $r) {
                $xid = Helper::getIndexByOid($r->getOid());
                if (!isset($ifaces[$xid])) {
                    $ifaces[$xid] = [
                        'interface' => $this->parseInterface($xid),
                        'rx' => null,
                        'tx' => null,
                        'pretty' => ['rx' => 'N/A', 'tx' => 'N/A'],
                        '_pir' => ['rx' => null, 'tx' => null],
                        '_cir' => ['rx' => null, 'tx' => null],
                        '_fir' => ['rx' => null, 'tx' => null],
                    ];
                }
                $ifaces[$xid][$field][$direction] = (int)$r->getValue();
                if ($field !== '_pir') continue;
                if ($r->getValue() == 1000000000) {
                    $ifaces[$xid]['pretty'][$direction] = "∞";
                    continue;
                }
                $ifaces[$xid][$direction] = (int)$r->getValue();
                $val = round($r->getValue() / 1000, 1);
                $ifaces[$xid]['pretty'][$direction] = $val >= 1000 ? round($val / 1000, 1) . "G" : $val . "M";
            }
        }
        ksort($ifaces);
        return array_values($ifaces);
    }


    /**
     * @param array $filter
     * @return $this|AbstractModule
     * @throws Exception
     */
    public function run($filter = [])
    {
        if(isset($filter['load_only'])) {
            $oids = [];
            $loadOnly = explode(",", $filter['load_only']);
            if(in_array("pir", $loadOnly)) {
                $oids[] = $this->oids->getOidByName('ont.bandwidthTxPIR');
                $oids[] = $this->oids->getOidByName('ont.bandwidthRxPIR');
            }
            if(in_array("cir", $loadOnly)) {
                $oids[] = $this->oids->getOidByName('ont.bandwidthTxCIR');
                $oids[] = $this->oids->getOidByName('ont.bandwidthRxCIR');
            }
            if(in_array("fir", $loadOnly)) {
                $oids[] = $this->oids->getOidByName('ont.bandwidthTxFIR');
                $oids[] = $this->oids->getOidByName('ont.bandwidthRxFIR');
            }
        } else {
           $oids = $this->oids->getOidsByRegex('ont\.bandwidth.*');
        }
        $oids = array_map(function ($e) {return $e->getOid();}, $oids);

        if(!empty($filter['interface'])) {
            $iface = $this->parseInterface($filter['interface']);
            $oids = array_map(function ($e) use ($iface) {
                return $e . "." . $iface['xid'];
            }, $oids);
            $oids = array_map(function ($e) {return Oid::init($e); }, $oids);
            $this->response = $this->formatResponse($this->snmp->get($oids));
        } else {
            $oids = array_map(function ($e) {return Oid::init($e); }, $oids);
            $this->response = $this->formatResponse($this->snmp->walk($oids));
        }
        return $this;
    }
}

