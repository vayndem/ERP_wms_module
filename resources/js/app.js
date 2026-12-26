import pasangTooltip from './tooltip';
import './bootstrap';
import Alpine from 'alpinejs';
import wmsDataTable, { wmsExtend } from './data-table';
import initTaskCharts from './task-chart';
import notifikasiLonceng from './notification-bell';
import './format';
import './alert';
import './form-ui';
import './ajax-modal';
import './smart-picker';
import './number-format';
import './form-autosave';
import './app-shell';
import pasangTabel from './tabel';

window.Alpine = Alpine;
window.wmsDataTable = wmsDataTable;
window.wmsExtend = wmsExtend;
Alpine.data('wmsDataTable', wmsDataTable);
Alpine.data('notifikasiLonceng', notifikasiLonceng);
Alpine.start();
initTaskCharts();

pasangTooltip();

pasangTabel();
