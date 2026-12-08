import Alpine from 'alpinejs';
import L from 'leaflet';
import { registerSolarVision } from './solar-vision';

window.Alpine = Alpine;
window.L = L;

registerSolarVision(Alpine);

Alpine.start();
