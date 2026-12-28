import Extend from 'flarum/common/extenders';
import app from 'flarum/admin/app';

export default [
  new Extend.Admin()
    .setting(() => ({
      setting: 'fof-oauth.clientfence.connection',
      type: 'password',
      autocomplete: 'new-password',
      label: app.translator.trans('cpfence-clientfence.admin.connection'),
      help: app.translator.trans('cpfence-clientfence.admin.connection_help'),
    }))
    .permission(
      () => ({
        icon: 'fas fa-shield-alt',
        label: app.translator.trans('cpfence-clientfence.admin.view_services'),
        permission: 'clientfence.viewServices',
      }),
      'moderate'
    ),
];
