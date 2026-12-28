import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import type User from 'flarum/common/models/User';
import type RequestError from 'flarum/common/utils/RequestError';
import type Mithril from 'mithril';

interface ServicesPanelAttrs extends ComponentAttrs {
  user: User;
}

interface Answer {
  /** Null when the portal's settings hide the services. */
  services: { name: string; status: 'active' | 'failed_renew' }[] | null;
  since: string | null;
  client_url: string | null;
}

/**
 * What the portal says about a member, asked each time the profile opens and kept only in this component.
 */
export default class ServicesPanel extends Component<ServicesPanelAttrs> {
  answer: Answer | null = null;
  message: Mithril.Children = null;

  oninit(vnode: Mithril.Vnode<ServicesPanelAttrs, this>) {
    super.oninit(vnode);

    app
      .request<Answer>({
        method: 'GET',
        url: `${app.forum.attribute('apiUrl')}/clientfence/services/${this.attrs.user.id()}`,
        errorHandler: () => {},
      })
      .then(
        (answer) => {
          this.answer = answer;
        },
        (error: RequestError) => {
          this.message = (error.response?.message as string) || app.translator.trans('cpfence-clientfence.forum.no_answer');
        }
      )
      // Requests are in the background by default, so Mithril doesn't redraw after them.
      .then(() => m.redraw());
  }

  view() {
    return (
      <div className="container">
        <section className="ClientFenceServices">
          <div className="ClientFenceServices-header">
            <h2>{app.translator.trans('cpfence-clientfence.forum.services', { name: app.forum.attribute('clientFenceName') })}</h2>
            {this.answer?.client_url && (
              <a href={this.answer.client_url} target="_blank" rel="noopener">
                {app.translator.trans('cpfence-clientfence.forum.open_client')}
              </a>
            )}
          </div>
          {this.answer ? this.services(this.answer) : this.message ? <p>{this.message}</p> : <LoadingIndicator size="small" display="inline" />}
        </section>
      </div>
    );
  }

  services({ services, since }: Answer) {
    if (!services) return <p>{app.translator.trans('cpfence-clientfence.forum.hidden')}</p>;

    return [
      services.length ? (
        <ul>
          {services.map(({ name }) => (
            <li>
              <span>{name}</span>
              {/* A failed renewal is a fault of the portal's side: the service is still active. */}
              <span className="ClientFenceServices-status">{app.translator.trans('cpfence-clientfence.forum.active')}</span>
            </li>
          ))}
        </ul>
      ) : (
        <p>{app.translator.trans('cpfence-clientfence.forum.no_services')}</p>
      ),
      <p className="ClientFenceServices-note">
        {since && (
          <span>
            {app.translator.trans('cpfence-clientfence.forum.since', {
              date: app.translator.formatDateTime(dayjs(since), 'core.lib.datetime_formats.scrubber'),
            })}
          </span>
        )}
        <span>{app.translator.trans('cpfence-clientfence.forum.read_now')}</span>
      </p>,
    ];
  }
}
