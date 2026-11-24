<?php


namespace SwitcherCore\Modules\CData;


use Exception;
use SnmpWrapper\Oid;

class OntOpticalInfoFD12 extends OntOpticalInfo
{
    public function run($filter = [])
    {
        $loadOnly = empty($filter['load_only']) ? null : array_map('trim', explode(',', $filter['load_only']));
        $onlyOltRx = $loadOnly === ['olt_rx'];

        $data = [];
        if (!$onlyOltRx) {
            parent::run($filter + ['interface' => null, 'load_only' => null]);
            foreach ($this->response as $row) {
                $data[$row['interface']['id']] = $row;
            }
        }

        if ($loadOnly === null || in_array('olt_rx', $loadOnly)) {
            try {
                $oltRx = $this->loadOltRx(empty($filter['interface']) ? null : $this->parseInterface($filter['interface']));
            } catch (Exception $e) {
                if ($onlyOltRx) {
                    throw $e;
                }
                $oltRx = [];
            }
            foreach ($oltRx as $id => $value) {
                if (!isset($data[$id])) {
                    $data[$id]['interface'] = $this->parseInterface($id);
                }
                $data[$id]['olt_rx'] = $value;
            }
        }

        $this->response = array_values($data);
        return $this;
    }

    /**
     * SNMP answers ~1s per ONU on FD1216S, CLI returns a whole PON port in ~1s.
     *
     * @return float[] indexed by ONU interface id
     */
    private function loadOltRx($interface)
    {
        if ($interface === null) {
            $ports = array_filter($this->getInterfacesIds(), function ($iface) {
                return $iface['type'] === 'PON';
            });
            return $this->loadOltRxByConsole($ports);
        }
        if ($interface['type'] === 'PON') {
            return $this->loadOltRxByConsole([$interface]);
        }
        if ($interface['type'] !== 'ONU') {
            return [];
        }

        $value = $this->loadOltRxBySnmp($interface['id']);
        if ($value !== null) {
            return [$interface['id'] => $value];
        }
        $port = $this->parseInterface($interface['parent']);
        return array_intersect_key($this->loadOltRxByConsole([$port]), [$interface['id'] => true]);
    }

    private function loadOltRxBySnmp($ontId)
    {
        if (!$this->model->getExtraParamByName('olt_rx_snmp')) {
            return null;
        }
        $oid = $this->oids->getOidByName('pon.portOpticalRxOfOnu')->getOid();
        foreach ($this->snmp->get([Oid::init("{$oid}.{$ontId}")]) as $resp) {
            if ($resp->error || !isset($resp->getResponse()[0])) {
                continue;
            }
            $value = $resp->getResponse()[0]->getValue();
            // Some firmwares return garbage here (e.g. +3.44 dBm instead of -26.36)
            if (is_numeric($value) && $value < 0) {
                return round((float)$value / 100, 2);
            }
        }
        return null;
    }

    private function loadOltRxByConsole($ports)
    {
        $bySlot = [];
        foreach ($ports as $port) {
            $bySlot[$port['_slot']][] = $port;
        }

        $result = [];
        $oldTimeout = $this->console->getStreamTimeout();
        // A busy OLT occasionally needs more than the default 5s to return the table
        $this->console->setStreamTimeout(30);
        try {
            foreach ($bySlot as $slot => $slotPorts) {
                $this->console->exec("interface epon 0/{$slot}");
                foreach ($slotPorts as $port) {
                    $output = $this->console->exec("show port ddm-info {$port['_port']} detail");
                    foreach ($this->parseOltRx($output) as $onuNum => $value) {
                        $result[(int)$port['id'] + $onuNum] = $value;
                    }
                }
                $this->console->exec('exit');
            }
        } finally {
            $this->console->setStreamTimeout($oldTimeout);
        }
        return $result;
    }

    private function parseOltRx($output)
    {
        $result = [];
        $inTable = false;
        foreach (preg_split('/\r\n|\r|\n/', $output) as $line) {
            if (preg_match('/^\s*ONT\s+RX power/i', $line)) {
                $inTable = true;
            } elseif ($inTable && preg_match('/^\s*(\d{1,3})\s+(-?\d+(?:\.\d+)?)\s*$/', $line, $m)) {
                $result[(int)$m[1]] = round((float)$m[2], 2);
            }
        }
        return $result;
    }
}
