<?php


namespace SwitcherCore\Modules\ZTE\C600Series;


/**
 * pon_onts_service_profile in the C-Data FD16xx format.
 * Traffic profiles are taken from `qos traffic-policy` of the ONU vport (ingress - up, egress - down).
 * Without interface only ONUs with bound policies are returned and service-port fields are null.
 */
class OntsServiceProfile extends ModuleAbstract
{
    public function run($params = [])
    {
        $profiles = $this->getModule('pon_traffic_profiles')->loadProfiles();
        $ids = [];
        foreach ($profiles as $p) {
            $ids[$p['name']] = $p['id'];
        }
        $this->response = !empty($params['interface'])
            ? $this->byInterface($params['interface'], $ids)
            : $this->allBindings($profiles, $ids);
        return $this;
    }

    private function byInterface($interface, $ids)
    {
        $conf = $this->getModule('zte_ont_configuration')->run(['interface' => $interface])->getPretty();
        $policies = ['ingress' => null, 'egress' => null];
        foreach ($conf['vport']['traffic_policies'] ?? [] as $policy) {
            $policies[$policy['direction']] = $policy['name'];
        }
        // политика висит на vport целиком, поэтому одинакова для всех его service-port
        $servicePorts = $conf['vport']['service_ports'] ?? [];
        if (!$servicePorts) {
            $servicePorts = [['service_port' => null, 'user_vlan' => null, 'vlan' => null]];
        }
        $entries = [];
        foreach ($servicePorts as $sp) {
            $entries[] = $this->entry($conf['interface'], $policies, $ids, $sp['service_port'], $sp['vlan'], $sp['user_vlan']);
        }
        return $entries;
    }

    private function allBindings($profiles, $ids)
    {
        $vports = [];
        foreach ($profiles as $p) {
            foreach ($p['_used_by'] as $u) {
                $vports[$u['vport']][$u['direction']] = $p['name'];
            }
        }
        $entries = [];
        foreach ($vports as $vport => $policies) {
            if (!preg_match('/^vport-(\d+\/\d+\/\d+)\.(\d+):\d+$/', $vport, $m)) continue;
            try {
                $iface = $this->parseInterface("gpon_onu-{$m[1]}:{$m[2]}");
            } catch (\Throwable $e) {
                continue;
            }
            $policies += ['ingress' => null, 'egress' => null];
            $entries[] = $this->entry($iface, $policies, $ids);
        }
        return $entries;
    }

    private function entry($iface, $policies, $ids, $servicePort = null, $svlan = null, $userVlan = null)
    {
        $id = function ($name) use ($ids) {
            return $name !== null && isset($ids[$name]) ? $ids[$name] : null;
        };
        return [
            'service_port_id' => $servicePort,
            'pon_port' => $iface['_port'],
            'onu_id' => $iface['_onu'],
            'svlan' => $svlan,
            'user_vlan' => $userVlan,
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
            'up_traffic_profile' => $id($policies['ingress']),
            'down_traffic_profile' => $id($policies['egress']),
            '_up_traffic_profile_name' => $policies['ingress'],
            '_down_traffic_profile_name' => $policies['egress'],
            'method' => null,
            'config_status' => null,
            'interface' => $iface,
        ];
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
