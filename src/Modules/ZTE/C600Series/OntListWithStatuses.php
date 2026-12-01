<?php


namespace SwitcherCore\Modules\ZTE\C600Series;


use Exception;
use SwitcherCore\Config\Objects\Oid;
use SwitcherCore\Modules\AbstractModule;
use SwitcherCore\Modules\Helper;
use SwitcherCore\Modules\ZTE\C600Series\ModuleAbstract;
use SwitcherCore\Switcher\Objects\WrappedResponse;

class OntListWithStatuses extends ModuleAbstract
{
    /**
     * @var WrappedResponse[]
     */
    protected $response = null;

    function getRaw()
    {
        return $this->response;
    }

    function getPretty()
    {
        return $this->response;
    }

    protected function formate($resp)
    {
        $ifaces = [];
        try {
            $data = $this->getResponseByName('gpon.ont.phaseState', $resp);
            if (!$data->error()) {
                foreach ($data->fetchAll() as $d) {
                    $xid = Helper::getIndexByOid($d->getOid(), 1) . "." . Helper::getIndexByOid($d->getOid());
                    if (!isset($ifaces[$xid])) {
                        $ifaces[$xid] = [
                            'interface' => $this->parseInterface($xid),
                            'status' => null,
                            'bind_status' => null,
                            'admin_state' => null,
                        ];
                    }
                    $ifaces[$xid]['status'] = $d->getParsedValue() == 'Online' ? 'Online' : 'Offline';
                    $ifaces[$xid]['bind_status'] = $d->getParsedValue();
                }
            }
        } catch (\Exception $e) {
        }
        try {
            $data = $this->getResponseByName('epon.ont.mgmtOnlineStatus', $resp);
            if (!$data->error()) {
                foreach ($data->fetchAll() as $d) {
                    $xid = Helper::getIndexByOid($d->getOid());
                    if (!isset($ifaces[$xid])) {
                        $ifaces[$xid] = [
                            'interface' => $this->parseInterface($xid),
                            'status' => null,
                            'bind_status' => null,
                            'admin_state' => null,
                        ];
                    }
                    $ifaces[$xid]['status'] = $d->getParsedValue() == 'online' ? 'Online' : 'Offline';
                    $ifaces[$xid]['bind_status'] = $d->getParsedValue();
                }
            }
        } catch (\Exception $e) {
        }
        try {
            $data = $this->getResponseByName('epon.ont.lastOfflineReason', $resp);
            if (!$data->error()) {
                foreach ($data->fetchAll() as $d) {
                    $xid = Helper::getIndexByOid($d->getOid());
                    if (!isset($ifaces[$xid])) {
                        $ifaces[$xid] = [
                            'interface' => $this->parseInterface($xid),
                            'status' => null,
                            'bind_status' => null,
                            'admin_state' => null,
                        ];
                    }
                    $ifaces[$xid]['bind_status'] = $ifaces[$xid]['status'] === 'Offline' ? $d->getParsedValue() : 'Online';
                }
            }
        } catch (\Exception $e) {
        }
        try {
            $data = $this->getResponseByName('gpon.ont.adminState', $resp);
            if (!$data->error()) {
                foreach ($data->fetchAll() as $d) {
                    $xid = Helper::getIndexByOid($d->getOid(), 1) . "." . Helper::getIndexByOid($d->getOid());
                    if (!isset($ifaces[$xid])) {
                        $ifaces[$xid] = [
                            'interface' => $this->parseInterface($xid),
                            'status' => null,
                            'bind_status' => null,
                            'admin_state' => null,
                        ];
                    }
                    $ifaces[$xid]['admin_state'] = $d->getParsedValue();
                }
            }
        } catch (\Exception $e) {
        }
        try {
            $data = $this->getResponseByName('epon.ont.adminState', $resp);
            if (!$data->error()) {
                foreach ($data->fetchAll() as $d) {
                    $xid = Helper::getIndexByOid($d->getOid());
                    if (!isset($ifaces[$xid])) {
                        $ifaces[$xid] = [
                            'interface' => $this->parseInterface($xid),
                            'status' => null,
                            'bind_status' => null,
                            'admin_state' => null,
                        ];
                    }
                    $ifaces[$xid]['admin_state'] = $d->getParsedValue();
                }
            }
        } catch (\Exception $e) {
        }
        return array_values(array_filter($ifaces, function ($e) {
            return $e['status'] != null || $e['admin_state'] != null || $e['bind_status'] != null;
        }));
    }

    /**
     * @param array $filter
     * @return $this|AbstractModule
     * @throws Exception
     */
    public function run($filter = [])
    {
        $loadOnly = ['status', 'bind_status', 'admin_state'];
        if (!empty($filter['load_only'])) {
            $loadOnly = array_map('trim', explode(",", $filter['load_only']));
        }
        $gpon = $this->isGponCardsExist();
        $epon = $this->isEponCardsExist();
        // по всем ONU GPON - одна команда консоли (~2 с) вместо SNMP walk phaseState + adminState (~8 с)
        $gponFromConsole = $gpon && empty($filter['interface']);

        $oidRequests = [];
        if (in_array('admin_state', $loadOnly)) {
            if ($gpon && !$gponFromConsole) $oidRequests[] = $this->oids->getOidByName('gpon.ont.adminState');
            if ($epon) $oidRequests[] = $this->oids->getOidByName('epon.ont.adminState');
        }
        if (in_array('status', $loadOnly)) {
            if ($gpon && !$gponFromConsole) $oidRequests[] = $this->oids->getOidByName('gpon.ont.phaseState');
            if ($epon) $oidRequests[] = $this->oids->getOidByName('epon.ont.mgmtOnlineStatus');
        }
        if (in_array('bind_status', $loadOnly)) {
            if ($epon) $oidRequests[] = $this->oids->getOidByName('epon.ont.lastOfflineReason');
        }
        $oids = array_map(function ($oid) {
            return $oid->getOid();
        }, $oidRequests);

        $response = [];
        if ($oids) {
            if (!empty($filter['interface'])) {
                $iface = $this->parseInterface($filter['interface']);
                $response = $this->formate($this->formatResponse($this->snmp->get(array_map(function ($e) use ($iface) {
                    return \SnmpWrapper\Oid::init($e . "." . $iface['_oid_id']);
                }, $oids))));
            } else {
                $response = $this->formate($this->formatResponse($this->snmp->walk(array_map(function ($e) {
                    return \SnmpWrapper\Oid::init($e);
                }, $oids))));
            }
        }
        if ($gponFromConsole) {
            $response = array_merge($this->gponStatesFromConsole($loadOnly), $response);
        }
        $this->response = $response;
        return $this;
    }

    // значения приводятся к SNMP (gpon.ont.phaseState / gpon.ont.adminState)
    const CONSOLE_PHASE_STATES = [
        'working' => 'Online',
        'dyinggasp' => 'PowerOff',
        'los' => 'LOS',
        'offline' => 'Offline',
        'logging' => 'Logging',
        'syncmib' => 'SyncMib',
        'authfailed' => 'AuthFailed',
    ];
    const CONSOLE_ADMIN_STATES = [
        'enable' => 'Enabled',
        'disable' => 'Disabled',
    ];

    /**
     * `show gpon onu state`: OnuIndex, Admin state, OMCC state, Phase state, Speed mode
     */
    protected function gponStatesFromConsole($loadOnly)
    {
        $output = $this->telnet->exec("show gpon onu state", true, '#\s*$');
        $result = [];
        foreach (preg_split('/\r?\n/', $output) as $line) {
            if (!preg_match('/^(\d+\/\d+\/\d+:\d+)\s+(\S+)\s+\S+\s+(\S+)/', trim($line), $m)) {
                continue;
            }
            $phase = self::CONSOLE_PHASE_STATES[strtolower($m[3])] ?? $m[3];
            $statusLoaded = in_array('status', $loadOnly);
            $result[] = [
                'interface' => $this->parseInterface("gpon_onu-{$m[1]}"),
                'status' => $statusLoaded ? ($phase == 'Online' ? 'Online' : 'Offline') : null,
                'bind_status' => $statusLoaded ? $phase : null,
                'admin_state' => in_array('admin_state', $loadOnly) ? (self::CONSOLE_ADMIN_STATES[strtolower($m[2])] ?? $m[2]) : null,
            ];
        }
        return array_values(array_filter($result, function ($e) {
            return $e['status'] != null || $e['admin_state'] != null || $e['bind_status'] != null;
        }));
    }

    public function getPrettyFiltered($filter = [])
    {
        return $this->getPretty();
    }
}

