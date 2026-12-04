<?php


namespace SwitcherCore\Modules\Dlink\CableDiag;

use SnmpWrapper\Oid;
use SnmpWrapper\Request\PoollerRequest;
use SwitcherCore\Exceptions\IncompleteResponseException;
use SwitcherCore\Modules\Dlink\SwitchesPortAbstractModule;
use SwitcherCore\Modules\Helper;


// rlPhyTest (RADLAN): статус и расстояние до проблемы по кабелю целиком, без разбивки по парам
class DGS3100Parser extends SwitchesPortAbstractModule
{
    const TEST_CABLE_STATUS = 2;
    const TEST_CABLE_FAULT = 3;
    const TEST_TRANSCEIVER_TEMP = 5;
    // alaskaPhyStatus
    const STATUSES = [
        1 => 'OK',
        2 => 'OK',
        3 => 'NoCable',
        4 => 'Open',
        5 => 'Short',
        6 => 'Bad',
        7 => 'ImpedanceMismatch',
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
        // массовый тест по всем портам устройство не выдерживает — только по одному порту
        if ($this->model->getExtraParamByName('only_manual_diag') && !$filter['interface']) {
            $this->formatedResponse = [];
            return $this;
        }
        $ports_list = $this->getPortList($filter);
        $this->activateDiag($ports_list)->waitToDiag($ports_list);

        $result = [];
        foreach ($ports_list as $port) {
            $resultOid = $this->oids->getOidByName('rlPhyTest.result')->getOid();
            $this->response = $this->formatResponse($this->snmp->get([
                Oid::init("{$resultOid}.{$port}." . self::TEST_CABLE_STATUS),
                Oid::init("{$resultOid}.{$port}." . self::TEST_CABLE_FAULT),
            ]));
            $status = null;
            $length = null;
            foreach ($this->getResponseByName('rlPhyTest.result')->fetchAll() as $d) {
                if (Helper::getIndexByOid($d->getOid()) == self::TEST_CABLE_STATUS) {
                    $status = self::STATUSES[$d->getValue()] ?? 'Unknown';
                } else {
                    $length = (int)$d->getValue();
                }
            }
            $result[] = [
                'interface' => $this->parseInterface($port),
                'status' => $status,
                'length' => $length,
                'pairs' => [],
            ];
        }
        $this->formatedResponse = $result;
        return $this;
    }

    protected function activateDiag($ports_list)
    {
        foreach ($ports_list as $port) {
            $response = $this->formatResponse($this->snmp->set(
                Oid::init($this->oids->getOidByName('rlPhyTest.setType')->getOid() . ".{$port}",
                    false,
                    PoollerRequest::TypeIntegerValue,
                    self::TEST_CABLE_STATUS
                )));
            if (!isset($response['rlPhyTest.setType'])) {
                throw new IncompleteResponseException("No response from device");
            } elseif ($response['rlPhyTest.setType']->error()) {
                throw new IncompleteResponseException($response['rlPhyTest.setType']->error());
            }
        }
        return $this;
    }

    protected function waitToDiag($ports_list)
    {
        for ($i = 0; $i < 100; $i++) {
            usleep(200000);
            foreach ($ports_list as $k => $port) {
                $response = $this->formatResponse($this->snmp->get([
                    Oid::init($this->oids->getOidByName('rlPhyTest.status')->getOid() . ".{$port}." . self::TEST_CABLE_STATUS)
                ]));
                if (isset($response['rlPhyTest.status']) && !$response['rlPhyTest.status']->error()
                    && $response['rlPhyTest.status']->fetchOne()->getParsedValue() != 'InProgress') {
                    unset($ports_list[$k]);
                }
            }
            if (count($ports_list) == 0) {
                return $this;
            }
        }
        throw new IncompleteResponseException("Not all ports are diagnosted");
    }

    protected function getPortList($filter)
    {
        if ($filter['interface']) {
            return [$this->parseInterface($filter['interface'])['id']];
        }
        $this->response = $this->formatResponse($this->snmp->walk([
            Oid::init($this->oids->getOidByName('if.OperStatus')->getOid()),
            Oid::init($this->oids->getOidByName('rlPhyTest.result')->getOid()),
        ]));
        // порты с вставленным SFP (есть температура трансивера) — не медь
        $fiber = [];
        foreach ($this->getResponseByName('rlPhyTest.result')->fetchAll() as $d) {
            if (Helper::getIndexByOid($d->getOid()) == self::TEST_TRANSCEIVER_TEMP) {
                $fiber[] = Helper::getIndexByOid($d->getOid(), 1);
            }
        }
        $ports_list = [];
        foreach ($this->getResponseByName('if.OperStatus')->fetchAll() as $d) {
            $port = Helper::getIndexByOid($d->getOid());
            if ($port > $this->model->getPorts() || in_array($port, $fiber)) continue;
            if (!$this->model->getExtra()['diag_linkup'] && $d->getParsedValue() == 'Up') continue;
            $ports_list[] = $port;
        }
        return $ports_list;
    }
}
