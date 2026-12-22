import './bootstrap';
import { initMobileLists } from './mobile-list';

window.initMobileLists = initMobileLists;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initMobileLists());
} else {
    initMobileLists();
}
