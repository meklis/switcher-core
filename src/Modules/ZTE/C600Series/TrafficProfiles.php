<?php


namespace SwitcherCore\Modules\ZTE\C600Series;


use Exception;

/**
 * QoS traffic-profiles in the common pon_traffic_profiles format.
 * Profile is bound to ONU vport by `qos traffic-policy <profile name> direction ingress|egress`.
 */
class TrafficProfiles extends ModuleAbstract
{
    public function run($params = [])
    {
        $this->response = $this->loadProfiles();
        return $this;
    }

    /**
     * Only ids and names, one command.
     */
    function listProfiles()
    {
        if (!$this->telnet) {
            throw new Exception("Module required telnet connection");
        }
        $profiles = [];
        foreach (explode("\n", $this->telnet->exec("show qos traffic-profile")) as $line) {
            if (preg_match('/^No\.(\d+)\s+profile\s*:\s*(\S+)/', trim($line), $m)) {
                $profiles[] = ['id' => (int)$m[1], 'name' => $m[2]];
            }
        }
        return $profiles;
    }

    /**
     * @return array id, name, _cir, _pir, _cbs, _pbs, _bind
     */
    function loadProfiles()
    {
        if (!$this->telnet) {
            throw new Exception("Module required telnet connection");
        }
        $profiles = [];
        foreach (explode("\n", $this->telnet->exec("show qos traffic-profile")) as $line) {
            if (!preg_match('/^No\.(\d+)\s+profile\s*:\s*(\S+)/', trim($line), $m)) continue;
            $detail = $this->telnet->exec("show qos traffic-profile name {$m[2]}");
            $profile = ['id' => (int)$m[1], 'name' => $m[2]];
            $fields = [
                '_cir' => 'committed information rate',
                '_pir' => 'peak information rate',
                '_cbs' => 'committed burst size',
                '_pbs' => 'peak burst size',
                '_bind' => 'policy use number',
            ];
            foreach ($fields as $key => $title) {
                $profile[$key] = preg_match('/' . $title . '\s*:\s*(\d+)/', $detail, $v) ? (int)$v[1] : null;
            }
            $profiles[] = $profile;
        }
        return $profiles;
    }

    public function getPretty()
    {
        return $this->response;
    }

    public function getPrettyFiltered($filter = [])
    {
        return $this->response;
    }
}
