/* SPDX-License-Identifier: GPL-3.0-or-later */
(function ($) {
    'use strict';
    $(function () {
        var source = $('#st-contract-rows');
        if (!source.length) return;
        var pending = [], previous = null;
        function place(next) {
            if (!pending.length) return;
            var table = $('<table class="noborder centpercent subtotal-contract-lines"><tbody></tbody></table>');
            table.find('tbody').append(pending);
            if (next) $(next).prepend(table);
            else if (previous) $(previous).append(table);
            else table.insertBefore(source.closest('.tabsAction'));
            pending = [];
        }
        source.find('tbody > tr').each(function () {
            if (this.hasAttribute('data-st-service')) {
                var service = document.getElementById('contrat-line-container' + this.getAttribute('data-st-service'));
                if (service) {
                    place(service);
                    previous = service;
                }
            } else if (!$(this).hasClass('liste_titre')) {
                pending.push(this);
            }
        });
        place(null);
        source.remove();
        if (/^#row-st-\d+$/.test(location.hash)) {
            var row = document.getElementById(location.hash.slice(1));
            if (row) row.scrollIntoView({block: 'center'});
        }
    });
})(jQuery);
