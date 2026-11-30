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
        $this->response = array_map(function ($p) {
            unset($p['_used_by']);
            return $p;
        }, $this->loadProfiles());
        return $this;
    }

    /**
     * @return array id, name, _cir, _pir, _cbs, _pbs, _bind and _used_by - [[vport, direction], ...]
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
            preg_match_all('/traffic-policy:\s*(vport-\S+)\s+direction\s+(ingress|egress)/', $detail, $used, PREG_SET_ORDER);
            $profile['_used_by'] = array_map(function ($u) {
                return ['vport' => $u[1], 'direction' => $u[2]];
            }, $used);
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
