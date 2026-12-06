/**
 * Horde tooltips javascript.
 *
 * @copyright  2014-2015 Horde LLC
 * @license    LGPL-2.1 (http://www.horde.org/licenses/lgpl21)
 */

var Horde_ToolTips =
{
    // Vars used and defaulting to null: attached, timeout

    attachBehavior: function()
    {
        if (!this.attached) {
            document.addEventListener('mouseover', function(e) {
                var a = this.eventNode(e).closest('a[nicetitle]');
                if (a) {
                    this.onMouseover(e, $(a));
                }
            }.bind(this));
            document.addEventListener('mouseout', function(e) {
                if (this.eventNode(e).closest('a[nicetitle]')) {
                    this.out();
                }
            }.bind(this));
            document.addEventListener('focusin', function(e) {
                var a = this.eventNode(e).closest('a[nicetitle]');
                if (a) {
                    this.onFocus(e, $(a));
                }
            }.bind(this));
            document.addEventListener('focusout', function(e) {
                if (this.eventNode(e).closest('a[nicetitle]')) {
                    this.out();
                }
            }.bind(this));
            this.attached = true;
        }
    },

    eventNode: function(e)
    {
        var node = e.target;
        if (node && node.nodeType == Node.TEXT_NODE) {
            node = node.parentNode;
        }
        return node;
    },

    onMouseover: function(e, elt)
    {
        this.onOver(e, [ e.pageX, e.pageY ], elt);
    },

    onFocus: function(e, elt)
    {
        this.onOver(e, elt.cumulativeOffset(), elt);
    },

    onOver: function(e, p, elt)
    {
        if (this.timeout) {
            clearTimeout(this.timeout);
        }
        this.timeout = this.show.bind(this, e, p, elt).delay(0.3);
    },

    out: function()
    {
        var t = $('toolTip');

        if (this.timeout) {
            clearTimeout(this.timeout);
        }

        if (t) {
            t.hide();
        }
    },

    show: function(e, pos, elt)
    {
        var left, w,
            d = $('toolTip'),
            s_offset = document.viewport.getScrollOffsets(),
            v_dimens = document.viewport.getDimensions();

        if (d) {
            this.out();
        }

        if (!d) {
            d = new Element('DIV', {
                id: 'toolTip', className: 'nicetitle'
            }).hide();
            $(document.body).insert(d);
        }

        d.update('<pre>' + elt.readAttribute('nicetitle').evalJSON(true).invoke('toString').invoke('escapeHTML').join("<br>") + '</pre>');

        // Make sure all of the tooltip is visible.
        left = pos[0] + 10;
        w = d.getWidth();
        if ((left + w) > (v_dimens.width + s_offset.left)) {
            left = v_dimens.width - w - 40 + s_offset.left;
        }
        if (document.body.scrollWidth && ((left + w) > (document.body.scrollWidth + s_offset.left))) {
            left = document.body.scrollWidth - w - 25 + s_offset.left;
        }

        d.setStyle({
            left: Math.max(left, 5) + 'px',
            top: (pos[1] + 10) + 'px'
        }).show();
    }

};

if (typeof Horde_ToolTips_Autoload == 'undefined' || !Horde_ToolTips_Autoload) {
    document.addEventListener('DOMContentLoaded', Horde_ToolTips.attachBehavior.bind(Horde_ToolTips));
}
