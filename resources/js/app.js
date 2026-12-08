import Alpine from 'alpinejs';
import L from 'leaflet';
import { registerEliteVision } from './elite-vision';

window.Alpine = Alpine;
window.L = L;

registerEliteVision(Alpine);

Alpine.start();
