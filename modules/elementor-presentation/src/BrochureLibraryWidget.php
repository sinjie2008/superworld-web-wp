<?php
declare(strict_types=1);
namespace Superworld\ElementorNative;
final class BrochureLibraryWidget extends \Elementor\Widget_Base
{
    public function get_name(): string { return 'swn-brochure-library'; }
    public function get_title(): string { return 'Superworld Brochure Library'; }
    public function get_icon(): string { return 'eicon-document-file'; }
    public function get_categories(): array { return ['superworld-native']; }
    protected function is_dynamic_content(): bool { return true; }
    protected function render(): void { Brochures::renderLibrary(); }
}
