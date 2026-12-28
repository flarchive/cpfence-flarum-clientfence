# ClientFence for Flarum

Connects a [Flarum](https://flarum.org/) forum to a [ClientFence](https://clientfence.com/) client area.

- Clients sign in to the forum with their client area account.
- Their active services put them in the forum groups you choose. When no service for a group is active
  anymore, the group goes.
- Forum staff with the permission see a member's active services on the profile.

This is the forum's side. It needs a ClientFence installation with ClientFence Pro and its Flarum forum module.

## Requirements

- Flarum 2.1 or newer, PHP 8.3 or newer, HTTPS
- ClientFence 1.0.72-beta.5 or newer with [ClientFence Pro](https://clientfence.com/pro/flarum-forum/)

## Install

In the forum's folder, as the site's user:

```bash
composer require cpfence/flarum-clientfence
php flarum cache:clear
```

It also installs FoF OAuth, which draws the login button. Enable **FoF OAuth** first, then **ClientFence for Flarum**, and
paste the connection code from ClientFence. Every step, with pictures, is in the
[guide](https://clientfence.com/docs/pro/flarum-forum/).

## Update

```bash
composer update cpfence/flarum-clientfence
php flarum migrate
php flarum cache:clear
```

## Connect to another ClientFence

A new code from the same ClientFence keeps everything.

A code from a different ClientFence, or any code after **Reset Settings**, clears the links between accounts and the groups
the extension gave. Members then log in with their forum password and link their account again under
**Security > Linked accounts**. Who has no forum password yet sets one with **Forgot password**.

## Licence

[MIT](LICENSE)
