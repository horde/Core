/**
 * Provides the javascript for toggle quotes (Highlightquotes text filter).
 *
 * @author     Michael Slusarz <slusarz@horde.org>
 * @copyright  2011-2015 Horde LLC
 * @license    LGPL-2.1 (http://www.horde.org/licenses/lgpl21)
 */

var Horde_ToggleQuotes = {

    clickHandler: function(e)
    {
        if ((e.button===2)) {
            return;
        }

        var elt = e.target;

        if (elt.nodeType == Node.TEXT_NODE) {
            elt = elt.parentNode;
        }
        elt = $(elt);

        while (Object.isElement(elt)) {
            if (elt.match('SPAN.toggleQuoteShow')) {
                [ elt, elt.next() ].invoke('toggle');
                elt.next(1).blindDown({ duration: 0.2, queue: { position: 'end', scope: 'showquote', limit: 2 } });
            } else if (elt.match('SPAN.toggleQuoteHide')) {
                [ elt, elt.previous() ].invoke('toggle');
                elt.next().blindUp({ duration: 0.2, queue: { position: 'end', scope: 'showquote', limit: 2 } });
            }

            elt = elt.up();
        }
    }

};

document.addEventListener('click', Horde_ToggleQuotes.clickHandler.bind(Horde_ToggleQuotes));
