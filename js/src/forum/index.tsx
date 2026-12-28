import app from 'flarum/forum/app';
import { override } from 'flarum/common/extend';
import UserPage from 'flarum/forum/components/UserPage';
import ServicesPanel from './components/ServicesPanel';

app.initializers.add('cpfence-clientfence', () => {
  // The forum's attributes are read after the initializers.
  app.beforeMount(() => {
    const name = app.forum.attribute<string | null>('clientFenceName');
    if (!name) return;

    app.translator.addTranslations({
      // The name is shown as it is: an apostrophe is doubled and { } < are quoted for the message format.
      'fof-oauth.forum.providers.clientfence': name.replace(/'/g, "''").replace(/[{}<](.*[{}<])?/, "'$&'"),
      // The reference in en.yml always gives the English text; this one is in the forum's language.
      'fof-oauth.forum.log_in.with_clientfence_button': app.translator.translations['fof-oauth.forum.log_in.with_button'],
    });
  });

  override(UserPage.prototype, 'hero', function (original) {
    if (!app.forum.attribute('clientFenceName') || !app.forum.attribute('canViewClientFenceServices')) return original();

    return [original(), <ServicesPanel user={this.user!} />];
  });
});
