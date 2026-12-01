<?php


namespace SwitcherCore\Modules\ZTE\C600Series;


use SwitcherCore\Switcher\Console\ConsoleInterface;

/**
 * pon_onts_service_profile in the C-Data FD16xx format, parsed from vport running-config:
 * `service-port N user-vlan X vlan Y` and `qos traffic-policy <profile> direction ingress(up)|egress(down)`.
 */
class OntsServiceProfile extends ModuleAbstract
{
    /**
     * @Inject
     * @var ConsoleInterface
     */
    protected $console;

    // в конфиге встречаются строки "$", поэтому prompt только по "#" в конце вывода
    const PROMPT = '#\s*$';

    public function run($params = [])
    {
        if (!empty($params['interface'])) {
            $iface = $this->parseInterface($params['interface']);
            $output = $this->console->exec("show running-config-interface vport-{$iface['_shelf']}/{$iface['_slot']}/{$iface['_port']}.{$iface['_onu']}:1", true, self::PROMPT);
        } else {
            $output = $this->console->exec("show running-config msan", true, self::PROMPT);
        }
        $ids = [];
        foreach ($this->getModule('pon_traffic_profiles')->listProfiles() as $p) {
            $ids[$p['name']] = $p['id'];
        }
        $profiles = $this->parseTrafficProfiles($output, $ids);

        $this->response = [];
        foreach ($this->parseVports($output) as $vport) {
            try {
                $iface = $this->parseInterface("gpon_onu-{$vport['onu']}");
            } catch (\Throwable $e) {
                continue;
            }
            $servicePorts = $vport['service_ports'] ?: [['id' => null, 'user_vlan' => null, 'vlan' => null]];
            foreach ($servicePorts as $sp) {
                $up = $vport['policies']['ingress'];
                $down = $vport['policies']['egress'];
                $this->response[] = [
                    'service_port_id' => $sp['id'],
                    'pon_port' => $iface['_port'],
                    'onu_id' => $iface['_onu'],
                    'svlan' => $sp['vlan'],
                    'user_vlan' => $sp['user_vlan'],
                    'user_vlan_pri' => null,
                    'gem_id' => null,
                    'eth_type' => null,
                    'flow_type' => null,
                    'flow_param' => null,
                    'tag_action' => null,
                    'inner_vid' => null,
                    'inner_pri' => null,
                    'admin_status' => null,
                    'online_state' => null,
                    'description' => null,
                    'up_traffic_profile' => $up !== null && isset($ids[$up]) ? $ids[$up] : null,
                    'down_traffic_profile' => $down !== null && isset($ids[$down]) ? $ids[$down] : null,
                    '_up_traffic_profile_name' => $up,
                    '_down_traffic_profile_name' => $down,
                    '_up_traffic_profile_info' => $up !== null ? ($profiles[$up] ?? null) : null,
                    '_down_traffic_profile_info' => $down !== null ? ($profiles[$down] ?? null) : null,
                    'method' => null,
                    'config_status' => null,
                    'interface' => $iface,
                ];
            }
        }
        return $this;
    }

    /**
     * Profile definitions are present only in `show running-config msan`, not in the config of single vport.
     * @return array [name => [id, name, _cir, _pir, _cbs, _pbs]]
     */
    private function parseTrafficProfiles($output, $ids)
    {
        $profiles = [];
        preg_match_all('/^traffic-profile\s+(\S+)\s+cir\s+(\d+)\s+cbs\s+(\d+)\s+pir\s+(\d+)\s+pbs\s+(\d+)/m', $output, $m, PREG_SET_ORDER);
        foreach ($m as $p) {
            $profiles[$p[1]] = [
                'id' => $ids[$p[1]] ?? null,
                'name' => $p[1],
                '_cir' => (int)$p[2],
                '_pir' => (int)$p[4],
                '_cbs' => (int)$p[3],
                '_pbs' => (int)$p[5],
            ];
        }
        return $profiles;
    }

    /**
     * @return array [['onu' => '1/3/1:2', 'service_ports' => [...], 'policies' => [ingress, egress]], ...]
     */
    private function parseVports($output)
    {
        $vports = [];
        $current = null;
        foreach (preg_split('/\r?\n/', $output) as $line) {
            if (preg_match('/^interface vport-(\d+\/\d+\/\d+)\.(\d+):\d+\s*$/', $line, $m)) {
                $current = "{$m[1]}:{$m[2]}";
                // vport встречается в нескольких секциях (if-intf, MSAN) - собираем в одну запись
                if (!isset($vports[$current])) {
                    $vports[$current] = ['onu' => $current, 'service_ports' => [], 'policies' => ['ingress' => null, 'egress' => null]];
                }
                continue;
            }
            if ($current === null) continue;
            if (preg_match('/^\S/', $line)) {
                $current = null;
                continue;
            }
            if (preg_match('/^\s+service-port\s+(\d+)\s+user-vlan\s+(\d+)\s+vlan\s+(\d+)/', $line, $m)) {
                $vports[$current]['service_ports'][] = ['id' => (int)$m[1], 'user_vlan' => (int)$m[2], 'vlan' => (int)$m[3]];
            } elseif (preg_match('/^\s+qos\s+traffic-policy\s+(\S+)\s+direction\s+(ingress|egress)/', $line, $m)) {
                $vports[$current]['policies'][$m[2]] = $m[1];
            }
        }
        return array_values($vports);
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
