<?php


namespace SwitcherCore\Modules\Dlink;


use Exception;
use SnmpWrapper\Oid;
use SwitcherCore\Modules\AbstractModule;
use SwitcherCore\Modules\Helper;

/**
 * Port bandwidth control (config bandwidth_control) and advertised capability.
 * rx/tx are returned in kbit/s, null means no limit.
 */
class BandwidthInfo extends SwitchesPortAbstractModule
{
    // 0 - no_limit на большинстве моделей, 1024000 - no_limit на DES-30xx/3200 A1/1228
    const NO_LIMIT_VALUES = [0, 1024000, 1000000000];

    const MEDIUMS = [1 => 'copper', 100 => 'copper', 2 => 'fiber', 101 => 'fiber'];

    protected $response = [];

    function getRaw()
    {
        return $this->response;
    }

    protected function formate()
    {
        $extra = $this->model->getExtra();
        $multiplier = isset($extra['bandwidth_unit']) && $extra['bandwidth_unit'] === 'mbit' ? 1024 : 1;

        $ports = [];
        foreach ($this->getIndexes() as $index => $port) {
            $ports[$index] = [
                'interface' => $port,
                'rx' => null,
                'tx' => null,
                'pretty' => ['rx' => 'N/A', 'tx' => 'N/A'],
                '_raw' => ['rx' => null, 'tx' => null],
                '_capability' => null,
            ];
        }

        foreach (['rx' => 'dlink.BandwidthRxRate', 'tx' => 'dlink.BandwidthTxRate'] as $direction => $oidName) {
            if (!isset($this->response[$oidName]) || $this->response[$oidName]->error()) {
                continue;
            }
            foreach ($this->response[$oidName]->fetchAll() as $r) {
                $index = Helper::getIndexByOid($r->getOid());
                if (!isset($ports[$index])) continue;
                $raw = (int)$r->getValue();
                $ports[$index]['_raw'][$direction] = $raw;
                if (in_array($raw, self::NO_LIMIT_VALUES)) {
                    $ports[$index]['pretty'][$direction] = '∞';
                    continue;
                }
                $kbit = $raw * $multiplier;
                $ports[$index][$direction] = $kbit;
                $ports[$index]['pretty'][$direction] = $this->prettySpeed($kbit / 1024);
            }
        }

        if (isset($this->response['dlink.PortCtrlCapability']) && !$this->response['dlink.PortCtrlCapability']->error()) {
            // values в OID: номер бита (от старшего) => скорость в Мбит
            $bits = $this->oids->getOidByName('dlink.PortCtrlCapability')->getValues();
            foreach ($this->response['dlink.PortCtrlCapability']->fetchAll() as $r) {
                $index = Helper::getIndexByOid($r->getOid(), 1);
                if (!isset($ports[$index])) continue;
                $mediumId = (int)Helper::getIndexByOid($r->getOid());
                $medium = isset(self::MEDIUMS[$mediumId]) ? self::MEDIUMS[$mediumId] : (string)$mediumId;
                $hex = trim($r->getHexValue());
                $bin = Helper::hexToBinStr($hex);
                $max = null;
                foreach ($bits as $bit => $speed) {
                    if (isset($bin[$bit]) && $bin[$bit] === '1' && $speed > $max) {
                        $max = (int)$speed;
                    }
                }
                $ports[$index]['_capability'][$medium] = [
                    'max_speed' => $max,
                    'raw' => $hex,
                ];
            }
        }
        return $ports;
    }

    protected function prettySpeed($mbit)
    {
        if ($mbit >= 1000) {
            return round($mbit / 1000, 1) . "G";
        }
        return round($mbit, 1) . "M";
    }

    function getPretty()
    {
        return array_values($this->formate());
    }

    function getPrettyFiltered($filter = [])
    {
        $response = $this->formate();
        if (!empty($filter['interface'])) {
            $interface = $this->parseInterface($filter['interface']);
            $response = array_filter($response, function ($e) use ($interface) {
                return $e['interface']['id'] == $interface['id'];
            });
        }
        return array_values($response);
    }

    /**
     * @param array $filter
     * @return $this|AbstractModule
     * @throws Exception
     */
    public function run($filter = [])
    {
        $suffix = '';
        if (!empty($filter['interface'])) {
            $suffix = '.' . $this->parseInterface($filter['interface'])['id'];
        }
        $oids = [];
        foreach ($this->oids->getOidsByRegex('^dlink\.(BandwidthRxRate|BandwidthTxRate)$') as $oid) {
            $oids[] = Oid::init($oid->getOid() . $suffix);
        }
        // индекс capability - port.medium, часть моделей не отдает getnext внутри порта, поэтому всегда всю колонку
        foreach ($this->oids->getOidsByRegex('^dlink\.PortCtrlCapability$') as $oid) {
            $oids[] = Oid::init($oid->getOid());
        }
        if (!$oids) {
            throw new Exception("Bandwidth OIDs are not defined for this model");
        }
        $this->response = $this->formatResponse($this->snmp->walk($oids));
        return $this;
    }
}
