<?php


namespace SwitcherCore\Modules\CData\FD16xxV3;


/**
 * Traffic profiles (rate limits) in the common pon_traffic_profiles format.
 */
class TrafficProfiles extends GetProfiles
{
    public function run($filter = [])
    {
        $this->response = $this->loadTrafficFromConsole();
        return $this;
    }

    function getPretty()
    {
        return $this->response;
    }

    function getPrettyFiltered($filter = [], $fromCache = false)
    {
        return $this->response;
    }
}
