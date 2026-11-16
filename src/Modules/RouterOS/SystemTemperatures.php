<?php


namespace SwitcherCore\Modules\RouterOS;


use Exception;
use SnmpWrapper\Oid;
use SwitcherCore\Modules\AbstractModule;
use SwitcherCore\Switcher\Objects\WrappedResponse;

class SystemTemperatures extends \SwitcherCore\Modules\General\SystemTemperatures
{
    /**
     * @var WrappedResponse[]
     */
    protected $response = null;

    function getPrettyFiltered($filter = [])
    {
        $cpu = $this->getCpuTemperature();
        return [
            'main' => $cpu,
            'main_from' => $cpu !== null ? 'cpu' : null,
            'cpu' => $cpu,
            'board' => null,
            'cards' => null,
        ];
    }

    /**
     * Some RouterOS models have no temperature sensor - return null instead of error
     * @return float|null
     */
    protected function getCpuTemperature()
    {
        if (!$this->response || !isset($this->response['sensors.temperature.cpu'])) {
            return null;
        }
        $resp = $this->response['sensors.temperature.cpu'];
        if ($resp->error()) {
            return null;
        }
        try {
            $values = $resp->fetchAll();
        } catch (\Throwable $e) {
            return null;
        }
        if (!$values || !isset($values[0])) {
            return null;
        }
        $value = $values[0]->getValue();
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        return (float)$value / 10;
    }

    function getRaw()
    {
        return $this->response;
    }

    function getPretty()
    {
        return $this->response;
    }

    /**
     * @param array $filter
     * @return $this|AbstractModule
     * @throws Exception
     */
    public function run($filter = [])
    {
        $this->response = null;
        try {
            $returnedGets = $this->snmp->get([
                Oid::init($this->oids->getOidByName('sensors.temperature.cpu')->getOid())
            ]);
            $this->response = $this->formatResponse($returnedGets);
        } catch (\Throwable $e) {
            // Temperature sensor is not supported on this model (NoSuchInstance/NoSuchObject or SNMP error)
            $this->response = null;
        }
        return $this;
    }
}

