/**
 * imple.js - Horde core Imple code.
 *
 * Fires these events:
 * ===================
 * [IMPLE NAME]:do
 * Parameter: parameters list to send to the AJAX endpoint
 *
 * [IMPLE NAME]:complete
 * Parameter: response from AJAX endpoint
 *
 * @author     Michael Slusarz <slusarz@horde.org>
 * @copyright  2012-2015 Horde LLC
 * @license    LGPL-2.1 (http://www.horde.org/licenses/lgpl21)
 */

var HordeImple = {

    actions: $H(),

    runImple: function(id, e)
    {
        var params = this.actions.get(id);

        if (Object.isString(params)) {
            eval(params);
        } else {
            if (e.type == 'submit' && e.target.matches('FORM')) {
                params.imple_submit = Object.toJSON(e.target.serialize(true));
            }
            $(id).fire(params.imple + ':do', params);
            HordeCore.doAction('imple', params, {
                callback: this.impleCallback.bind(this, id)
            });
        }

        if (e) {
            e.preventDefault(); e.stopPropagation();
        }
    },

    impleCallback: function(id, r)
    {
        $(id).fire(this.actions.get(id).imple + ':complete', r);
    },

    // args = id, observe, params
    add: function(args)
    {
        if (args) {
            this.actions.set(args.id, args.params);
            $(args.id).addEventListener(args.observe, this.runImple.bind(this, args.id));
        }
    }

};
