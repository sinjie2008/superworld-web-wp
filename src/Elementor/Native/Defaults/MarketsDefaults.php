<?php
declare(strict_types=1);

namespace Superworld\Core\Elementor\Native\Defaults;

final class MarketsDefaults
{
    private static function website_url(mixed $url): string
    {
        if (!is_string($url) || $url === '' || $url[0] !== '/' || str_starts_with($url, '//')) {
            return is_string($url) ? $url : '';
        }

        return home_url($url);
    }

    public static function markets(): array
    {
        return array_map(static function (array $row): array { $row['image'] = []; $row['link'] = ['url' => self::website_url($row['link'])]; return $row; }, [
            ['key' => 'automotive', 'title' => 'Automotive', 'description' => 'Connected, sensing, control, and wireless vehicle electronics.', 'image' => '', 'link' => '/applications/automotive'],
            ['key' => 'ai-hpc', 'title' => 'AI, HPC & Emerging Tech', 'description' => 'Reliable power, filtering, and signal support for next-generation systems.', 'image' => '', 'link' => '/applications/communication'],
            ['key' => 'consumer', 'title' => 'Consumer', 'description' => 'Compact solutions for high-volume, space-sensitive electronics.', 'image' => '', 'link' => ''],
            ['key' => 'healthcare', 'title' => 'Healthcare Devices', 'description' => 'Reliable power, control, and wireless functions in medical-support electronics.', 'image' => '', 'link' => ''],
            ['key' => 'industrial-energy', 'title' => 'Industrial & Energy', 'description' => 'Power conversion, automation, and electrically noisy operating environments.', 'image' => '', 'link' => ''],
            ['key' => 'smart-home', 'title' => 'Smart Home', 'description' => 'Connected home controls and power management.', 'image' => '', 'link' => ''],
        ]);
    }

    public static function applications(): array
    {
        $rows = [];
        $groups = [
            'automotive' => [
                ['TCU', '', '/applications/automotive?application=tcu'],
                ['Sensing Camera', '', '/applications/automotive?application=sensing-camera'],
                ['Infotainment', '', '/applications/automotive?application=infotainment'],
                ['TPMS', '', '/applications/automotive?application=tpms'],
                ['Headlamp', '', '/applications/automotive?application=headlamp'],
                ['Keyless Entry System', '', '/applications/automotive?application=keyless-entry'],
                ['Wireless Charging', '', '/applications/automotive?application=wireless-charging'],
                ['ADAS', '', '/applications/automotive?application=adas'],
            ],
            'ai-hpc' => [
                ['AI/HPC Server', 'CPU, DC-DC Converter, LAN Interface, Hard Disk Drive, Network Adapter', '/applications/communication?system=server#superworld_electronics_applications_communication_find_the_right_series_by_communication_system'],
                ['Router', 'AC-DC Converter, DC-DC Converter, LAN Interface, WiFi Module, Ethernet Interface', '/applications/communication?system=router#superworld_electronics_applications_communication_find_the_right_series_by_communication_system'],
                ['Set Top Box', 'Interface, DC-DC Converter, Signal Processor, RF Tuner', '/applications/communication?system=settopbox#superworld_electronics_applications_communication_find_the_right_series_by_communication_system'],
            ],
            'consumer' => [
                ['Speakers', 'WiFi / Bluetooth, DC-DC Converter, Power Conditioning, Speaker, Headphone and Microphone', ''],
                ['Hearable Products', 'Connectivity, DC-DC Converter, Battery', ''],
                ['Unmanned Aerial Vehicle', 'Remote Control, Charger, Camera, Vehicle Control Module', ''],
                ['Robotic Cleaner', 'CPU, Wireless Connectivity', ''],
                ['Sensor', 'AC-DC Converter, DC-DC Converter, Display Panel', ''],
                ['Air Purifier', 'CPU, Driver Board, DC-DC Converter, Power Supply', ''],
            ],
            'healthcare' => [
                ['Blood Pressure Devices', 'Power Supply Unit, Display Panel, Wireless Connectivity, Wireless Charging, CPU', ''],
                ['Electronic Thermometer', 'Wireless Connectivity, Temperature Detection, CPU, Display Panel, Wireless Charging', ''],
            ],
            'industrial-energy' => [
                ['Industrial Robots', 'Controller Board', ''],
                ['3D Printers', 'Interface, WiFi Connection, Motor Driver, Power Supply', ''],
                ['Security Products', 'Camera Module, DC-DC Converter, WiFi, USB / HDMI', ''],
                ['Smart Meter', 'Power Supply Circuit, AC-DC Converter, Wireless Module, LED Lighting, AC Power', ''],
            ],
            'smart-home' => [
                ['Thermostat', 'Display Panel, Interface, Power Management', ''],
                ['Smart Coffee Machine', 'Power Board, Connectivity, NFC Module, Intelligent Control Board', ''],
                ['Keyless Entry Door Lock', 'Wireless Communication, Main Control Board, DC-DC Converter', ''],
            ],
        ];
        foreach ($groups as $group => $applications) {
            foreach ($applications as $index => [$title, $components, $link]) {
                $rows[] = ['market_key' => $group, 'title' => $title, 'components' => $components, 'link' => $link, 'image' => '', 'link_label' => $link ? 'Explore ' . $title : 'Details unavailable'];
            }
        }
        return array_map(static function (array $row): array { $row['image'] = []; $row['link'] = ['url' => self::website_url($row['link'])]; return $row; }, $rows);
    }
}
