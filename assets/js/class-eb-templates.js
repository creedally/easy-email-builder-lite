import { __ } from './eb-i18n.js';


const FONT = 'Arial, Helvetica, sans-serif';

function shade(hex, amount) {
  const m = /^#([0-9a-f]{6})$/i.exec(hex || '');
  if (!m) return hex || '#0E7C66';
  const n = parseInt(m[1], 16);
  const ch = (v) => Math.max(0, Math.min(255, Math.round(amount < 0 ? v * (1 + amount) : v + (255 - v) * amount)));
  const r = ch((n >> 16) & 255), g = ch((n >> 8) & 255), b = ch(n & 255);
  return '#' + [r, g, b].map(v => v.toString(16).padStart(2, '0')).join('');
}

export default function buildTemplates(factory, config) {
  const A = ((config && config.assetsUrl) || '') + 'images/templates/';
  const brand = factory.branding || {};
  const brandColor = brand.header_bg || '#0E7C66';

  const mk = (type, props, subtype) => {
    const b = factory.newBlock(type, subtype);
    Object.assign(b.props, props || {});
    return b;
  };
  const grad = (from, to, angle) => ({ enabled: true, from, to, angle: angle == null ? 180 : angle });
  const footer = (props) => mk('footer', Object.assign({ fontSize: 12, padY: 26 }, props));
  const design = (extra) => Object.assign({ width: 600, font: FONT, bg: '#F0F2F5' }, extra || {});

  const accountLayout = (heading, text, buttonText, buttonLink) => [
    mk('header', {
      text: brand.brand_name || __('Your Brand', 'easy-email-builder-lite'),
      bg: brand.header_bg || brandColor,
      color: brand.header_color || '#FFFFFF',
      fontSize: 22,
      align: 'center',
      padY: 28,
      layout: brand.brand_logo ? 'logo_text' : 'text_only',
      logo: brand.brand_logo || '',
      logoHeight: 40
    }),
    mk('heading', { text: heading, color: '#171B21', fontSize: 26, align: 'left', bold: true, padY: 28 }),
    mk('text', { text, color: '#3A4048', fontSize: 15, align: 'left', padY: 10, lineHeight: 1.6 }),
    mk('button', { text: buttonText, link: buttonLink, bg: brand.button_bg || brandColor, color: brand.button_color || '#FFFFFF', align: 'left', radius: 6, padY: 24, fontSize: 15 }),
    mk('divider', { color: '#E2E5EA', thickness: 1, padY: 8 }),
    footer({
      text: __('This is an automatic email from {{site.name}}.', 'easy-email-builder-lite'),
      unsub: __('Visit {{site.name}}', 'easy-email-builder-lite'),
      unsubUrl: '{{site.url}}',
      bg: brand.footer_bg || '#F7F8F9',
      color: brand.footer_color || '#9AA1AC'
    })
  ];

  return [
    {
      id: 'blank',
      name: __('Blank', 'easy-email-builder-lite'),
      description: __('An empty canvas — build from scratch.', 'easy-email-builder-lite'),
      category: __('Basic', 'easy-email-builder-lite'),
      thumb: '',
      design: design(),
      build: () => []
    },

    {
      id: 'account-new-user-registration',
      name: __('New user registration', 'easy-email-builder-lite'),
      description: __('Welcome a new user, show their account details, and send them to set a password.', 'easy-email-builder-lite'),
      category: __('Account Emails', 'easy-email-builder-lite'),
      thumb: 'thumb-account.svg',
      design: design(),
      build: () => accountLayout(
        __('Welcome to {{site.name}}, {{user.first_name|there}}!', 'easy-email-builder-lite'),
        __('Your account has been created.\n\n**Username:** {{user.user_name}}\n**Email:** {{user.email}}\n\nClick the button below to set your password and log in.', 'easy-email-builder-lite'),
        __('Set your password', 'easy-email-builder-lite'),
        '{{user.reset_password_link}}'
      )
    },

    {
      id: 'account-new-user-registration-admin',
      name: __('New user registration (admin)', 'easy-email-builder-lite'),
      description: __('Tell the site admin that a new user has registered, with their details.', 'easy-email-builder-lite'),
      category: __('Account Emails', 'easy-email-builder-lite'),
      thumb: 'thumb-account.svg',
      design: design(),
      build: () => accountLayout(
        __('New user registration', 'easy-email-builder-lite'),
        __('A new user has registered on {{site.name}}.\n\n**Name:** {{user.user_name}}\n**Email:** {{user.email}}', 'easy-email-builder-lite'),
        __('View users', 'easy-email-builder-lite'),
        String((config && config.listUrl) || '').replace(/admin\.php.*$/, 'users.php')
      )
    },

    {
      id: 'account-password-reset',
      name: __('Password reset', 'easy-email-builder-lite'),
      description: __('Password reset request with a secure reset button and a clear ignore notice.', 'easy-email-builder-lite'),
      category: __('Account Emails', 'easy-email-builder-lite'),
      thumb: 'thumb-account.svg',
      design: design(),
      build: () => accountLayout(
        __('Reset your password', 'easy-email-builder-lite'),
        __('Hi {{user.first_name|there}},\n\nWe received a request to reset the password for your {{site.name}} account. Click the button below to choose a new password.\n\nIf you did not ask for this, you can safely ignore this email.', 'easy-email-builder-lite'),
        __('Reset password', 'easy-email-builder-lite'),
        '{{user.reset_password_link}}'
      )
    },

    {
      id: 'account-password-changed',
      name: __('Password changed', 'easy-email-builder-lite'),
      description: __('Confirmation that an account password changed, with a quick recovery link.', 'easy-email-builder-lite'),
      category: __('Account Emails', 'easy-email-builder-lite'),
      thumb: 'thumb-account.svg',
      design: design(),
      build: () => accountLayout(
        __('Your password was changed', 'easy-email-builder-lite'),
        __('Hi {{user.first_name|there}},\n\nThis is a confirmation that the password for **{{user.email}}** on {{site.name}} was just changed.\n\nIf you did not make this change, please reset your password right away.', 'easy-email-builder-lite'),
        __('Reset password', 'easy-email-builder-lite'),
        '{{user.lostpassword_url}}'
      )
    },

    {
      id: 'referral-mint',
      name: __('Referral — Mint', 'easy-email-builder-lite'),
      description: __('Light and friendly: illustrated hero with a slanted mint panel, two-weight headline and a soft call to action.', 'easy-email-builder-lite'),
      category: __('Marketing', 'easy-email-builder-lite'),
      thumb: 'thumb-referral-mint.png',
      design: design({ bg: '#EEF3F0' }),
      build: () => [
        mk('image', { src: A + 'hero-referral.png', alt: __('Refer a friend', 'easy-email-builder-lite'), fullBleed: true, padY: 0, radius: 0, width: 100, align: 'center' }),
        mk('group', {
          widthMode: 'container', bg: '#D1FAE5', padX: 32, padY: 4, marginY: 0, radius: 28, roundCorners: 'bottom',
          blocks: [
            mk('heading', { text: __('Refer a friend.', 'easy-email-builder-lite'), fontSize: 46, fontWeight: 800, color: '#0B1F1A', align: 'left', letterSpacing: -1 }),
            mk('heading', { text: __('Reap the rewards.', 'easy-email-builder-lite'), fontSize: 46, fontWeight: 300, color: '#0B1F1A', align: 'left', letterSpacing: -1 })
          ]
        }),
        mk('text', { text: __('Sharing pays off for you and your network.', 'easy-email-builder-lite'), fontSize: 14, color: '#111827', align: 'center', padY: 30 }),
        mk('divider', { color: '#A7F3D0', thickness: 2, padY: 4 }),
        mk('text', { text: __('At {{site.name}}, we believe great tools are better when they\'re shared.', 'easy-email-builder-lite'), fontSize: 17, color: '#111827', align: 'center', lineHeight: 1.5, padY: 22 }),
        mk('text', { text: __('When someone you refer signs up for a paid plan, you\'ll receive a **$25 account credit,** and they\'ll get an **extra 30 days free.**', 'easy-email-builder-lite'), fontSize: 17, color: '#111827', align: 'center', lineHeight: 1.5, padY: 4 }),
        mk('button', { text: __('Share my referral link', 'easy-email-builder-lite'), link: '{{site.url}}', bg: '#064E3B', color: '#FFFFFF', radius: 40, padY: 30, fontSize: 15 }),
        footer({ text: __('You\'re receiving this email because you have an account at {{site.name}}.', 'easy-email-builder-lite'), unsub: __('Unsubscribe', 'easy-email-builder-lite'), unsubUrl: '{{unsubscribe.url}}', bg: '#F0FDF4', color: '#6B7280' })
      ]
    },

    {
      id: 'launch-midnight',
      name: __('Product launch — Midnight', 'easy-email-builder-lite'),
      description: __('Dark, premium announcement: big product name, holographic hero, price + download bar and a gradient feature band.', 'easy-email-builder-lite'),
      category: __('Marketing', 'easy-email-builder-lite'),
      thumb: 'thumb-launch-midnight.png',
      design: design({ bg: '#0B1220' }),
      build: () => [
        mk('group', {
          widthMode: 'full', bg: '#0B1220', padX: 24, padY: 40, marginY: 0,
          blocks: [
            mk('heading', { text: __('Introducing', 'easy-email-builder-lite'), fontSize: 22, fontWeight: 400, color: '#E5E7EB', align: 'center' }),
            mk('heading', { text: '{{site.name}}', fontSize: 58, fontWeight: 500, color: '#A5B4FC', align: 'center', letterSpacing: -1 }),
            mk('image', { src: A + 'hero-holo.png', alt: __('Product hero', 'easy-email-builder-lite'), width: 100, radius: 0, align: 'center' }),
            mk('heading', { text: __('A smarter way to move ahead.', 'easy-email-builder-lite'), fontSize: 26, fontWeight: 500, color: '#F1F5F9', align: 'center' }),
            mk('text', { text: __('{{site.name}} keeps everything you need in one secure place, so you can focus on what matters and move forward with total confidence.', 'easy-email-builder-lite'), fontSize: 14, color: '#CBD5E1', align: 'center', lineHeight: 1.65 })
          ]
        }),
        mk('group', {
          widthMode: 'full', bg: '#FFFFFF', padX: 12, padY: 8, marginY: 0,
          blocks: [
            (() => {
              const sec = mk('section', { padY: 6, padX: 4, valign: 'middle', columns: [{ width: 30, blocks: [] }, { width: 40, blocks: [] }, { width: 30, blocks: [] }] });
              sec.props.columns[0].blocks = [mk('text', { text: __('Learn more', 'easy-email-builder-lite'), fontSize: 14, color: '#111827', align: 'center', lineHeight: 1.4 })];
              sec.props.columns[1].blocks = [mk('button', { text: __('Download app', 'easy-email-builder-lite'), link: '{{site.url}}', bg: '#4F6BE0', color: '#FFFFFF', radius: 30, align: 'center', fontSize: 14 })];
              sec.props.columns[2].blocks = [mk('text', { text: '$9.95/month', fontSize: 14, color: '#111827', align: 'center', lineHeight: 1.4 })];
              return sec;
            })()
          ]
        }),
        mk('group', {
          widthMode: 'full', bg: '#6D7BEA', gradient: grad('#4F6BE0', '#9C8CF0', 180), padX: 8, padY: 26, marginY: 0,
          blocks: [
            (() => {
              const sec = mk('section', { padY: 4, padX: 8, stackOnMobile: true, columns: [{ width: 33, blocks: [] }, { width: 34, blocks: [] }, { width: 33, blocks: [] }] });
              const feature = (title, text) => [
                mk('heading', { text: title, fontSize: 16, fontWeight: 700, color: '#FFFFFF', align: 'center' }),
                mk('text', { text, fontSize: 13, color: '#E0E7FF', align: 'center', lineHeight: 1.55 })
              ];
              sec.props.columns[0].blocks = feature(__('Lightning-fast setup', 'easy-email-builder-lite'), __('Get up and running in minutes, not days.', 'easy-email-builder-lite'));
              sec.props.columns[1].blocks = feature(__('One-tap switching', 'easy-email-builder-lite'), __('Move between workspaces instantly.', 'easy-email-builder-lite'));
              sec.props.columns[2].blocks = feature(__('Stunning insights', 'easy-email-builder-lite'), __('See everything in vibrant, live dashboards.', 'easy-email-builder-lite'));
              return sec;
            })()
          ]
        }),
        footer({ text: __('You\'re receiving this email because you signed up at {{site.name}}.', 'easy-email-builder-lite'), unsub: __('Unsubscribe', 'easy-email-builder-lite'), unsubUrl: '{{unsubscribe.url}}', bg: '#0B1220', color: '#94A3B8' })
      ]
    },

    {
      id: 'welcome-deep-space',
      name: __('Welcome — Deep space', 'easy-email-builder-lite'),
      description: __('Bold onboarding email: giant brand wordmark on a blue-to-black gradient, glowing hero and a 3-step checklist.', 'easy-email-builder-lite'),
      category: __('Onboarding', 'easy-email-builder-lite'),
      thumb: 'thumb-welcome-deep-space.png',
      design: design({ bg: '#05060F' }),
      build: () => [
        mk('group', {
          widthMode: 'full', bg: '#05060F', gradient: grad('#2A2FE8', '#05060F', 180), padX: 16, padY: 34, marginY: 0,
          blocks: [
            mk('heading', { text: __('Welcome to', 'easy-email-builder-lite'), fontSize: 18, fontWeight: 700, color: '#C4B5FD', align: 'center' }),
            mk('heading', { text: '{{site.name}}', fontSize: 68, fontWeight: 800, color: '#DDD0FF', align: 'center', letterSpacing: -2 })
          ]
        }),
        mk('group', {
          widthMode: 'full', bg: '#05060F', padX: 0, padY: 0, marginY: 0,
          blocks: [mk('image', { src: A + 'hero-laptop.png', alt: __('Welcome', 'easy-email-builder-lite'), width: 100, radius: 0, align: 'center' })]
        }),
        mk('group', {
          widthMode: 'full', bg: '#05060F', padX: 32, padY: 6, marginY: 0,
          blocks: [
            mk('text', { text: __('Glad you\'re here. Most new accounts get to their first useful moment in under five minutes. Here\'s how to be one of them.', 'easy-email-builder-lite'), fontSize: 16, color: '#E5E7EB', align: 'center', lineHeight: 1.65 }),
            mk('iconlist', {
              color: '#CBD5E1', fontSize: 15, padY: 8,
              items: [
                { id: factory.utils.uid('ic'), icon: '①', text: __('Create your first project', 'easy-email-builder-lite') },
                { id: factory.utils.uid('ic'), icon: '②', text: __('Invite your teammates', 'easy-email-builder-lite') },
                { id: factory.utils.uid('ic'), icon: '③', text: __('Connect the tools you already use', 'easy-email-builder-lite') }
              ]
            }),
            mk('spacer', { height: 8 }),
            mk('button', { text: __('Go to my dashboard', 'easy-email-builder-lite'), link: '{{site.url}}', bg: '#FFFFFF', color: '#0B0B2A', radius: 40, align: 'center', fontSize: 15 }),
            mk('spacer', { height: 18 })
          ]
        }),
        footer({ text: __('Sent by {{site.name}} to {{customer.email|you}}.', 'easy-email-builder-lite'), unsub: __('Unsubscribe', 'easy-email-builder-lite'), unsubUrl: '{{unsubscribe.url}}', bg: '#05060F', color: '#6B7280' })
      ]
    },

    {
      id: 'order-modern',
      name: __('Order confirmation — Modern', 'easy-email-builder-lite'),
      description: __('WooCommerce order email: branded gradient header, styled item list with totals, shipping + customer cards.', 'easy-email-builder-lite'),
      category: __('WooCommerce', 'easy-email-builder-lite'),
      thumb: 'thumb-order-modern.png',
      design: design({ bg: '#F3F4F6' }),
      build: () => [
        mk('group', {
          widthMode: 'full', bg: brandColor, gradient: grad(brandColor, shade(brandColor, -0.35), 135), padX: 32, padY: 36, marginY: 0,
          blocks: [
            mk('heading', { text: __('Order confirmed', 'easy-email-builder-lite'), fontSize: 12, fontWeight: 700, color: shade(brandColor, 0.75), align: 'left', letterSpacing: 2, textTransform: 'uppercase' }),
            mk('heading', { text: __('Thanks for your order, {{customer.first_name|there}}!', 'easy-email-builder-lite'), fontSize: 30, fontWeight: 800, color: '#FFFFFF', align: 'left' }),
            mk('text', { text: __('We\'ve received order #{{order.number}} and we\'re getting it ready. We\'ll email you again as soon as it ships.', 'easy-email-builder-lite'), fontSize: 15, color: shade(brandColor, 0.85), align: 'left', lineHeight: 1.6 })
          ]
        }),
        mk('spacer', { height: 10 }),
        mk('woo', {}, 'order'),
        mk('woo', {}, 'shipping'),
        mk('woo', {}, 'customer'),
        mk('button', { text: __('View your order', 'easy-email-builder-lite'), link: '{{order.view_url}}', radius: 10, padY: 26 }),
        mk('woo', { title: __('Need help?', 'easy-email-builder-lite') }, 'store_address'),
        footer({ text: __('© {{site.year}} {{site.name}}. All rights reserved.', 'easy-email-builder-lite'), unsub: __('Manage email preferences', 'easy-email-builder-lite'), unsubUrl: '{{unsubscribe.url}}', bg: '#FFFFFF', color: '#9AA1AC' })
      ]
    },

    {
      id: 'coupon-bold',
      name: __('Coupon & win-back — Bold', 'easy-email-builder-lite'),
      description: __('Vivid promo: gradient hero, a dashed coupon card that pulls a real WooCommerce coupon, and a featured product.', 'easy-email-builder-lite'),
      category: __('WooCommerce', 'easy-email-builder-lite'),
      thumb: 'thumb-coupon-bold.png',
      design: design({ bg: '#F5F3FF' }),
      build: () => [
        mk('group', {
          widthMode: 'full', bg: '#6D28D9', gradient: grad('#7C3AED', '#4C1D95', 160), padX: 32, padY: 44, marginY: 0,
          blocks: [
            mk('heading', { text: __('A little something for you', 'easy-email-builder-lite'), fontSize: 12, fontWeight: 700, color: '#DDD6FE', align: 'center', letterSpacing: 2, textTransform: 'uppercase' }),
            mk('heading', { text: __('Take {{coupon.amount|10% off}} your next order', 'easy-email-builder-lite'), fontSize: 34, fontWeight: 800, color: '#FFFFFF', align: 'center' }),
            mk('text', { text: __('Use the code below at checkout, {{customer.first_name|friend}}. It\'s our way of saying thanks.', 'easy-email-builder-lite'), fontSize: 15, color: '#EDE9FE', align: 'center', lineHeight: 1.6 })
          ]
        }),
        mk('spacer', { height: 8 }),
        mk('woo', { accent: '#7C3AED' }, 'coupon'),
        mk('button', { text: __('Shop now', 'easy-email-builder-lite'), link: '{{site.url}}', bg: '#7C3AED', color: '#FFFFFF', radius: 40, padY: 22 }),
        mk('heading', { text: __('Picked for you', 'easy-email-builder-lite'), fontSize: 20, align: 'center', padY: 12 }),
        mk('woo', { accent: '#7C3AED' }, 'product'),
        footer({ text: __('You\'re receiving this because you shop with {{site.name}}.', 'easy-email-builder-lite'), unsub: __('Unsubscribe', 'easy-email-builder-lite'), unsubUrl: '{{unsubscribe.url}}', bg: '#FFFFFF', color: '#9AA1AC' })
      ]
    },

    {
      id: 'classic-shipped',
      name: __('Classic — Order shipped', 'easy-email-builder-lite'),
      description: __('The original simple layout: header, banner, order card, button and footer.', 'easy-email-builder-lite'),
      category: __('WooCommerce', 'easy-email-builder-lite'),
      thumb: 'thumb-classic-shipped.png',
      design: design(),
      build: () => {
        const columns = mk('section', { padY: 10, padX: 16, stackOnMobile: true, columns: [{ width: 50, blocks: [] }, { width: 50, blocks: [] }] });
        const note = (title, text) => [
          mk('heading', { text: title, fontSize: 17, color: '#171B21', align: 'left' }),
          mk('text', { text, fontSize: 14, color: '#3A4048', align: 'left', lineHeight: 1.55 })
        ];
        columns.props.columns[0].blocks = note(__('Free shipping', 'easy-email-builder-lite'), __('On every order over $50, straight to your door.', 'easy-email-builder-lite'));
        columns.props.columns[1].blocks = note(__('Easy returns', 'easy-email-builder-lite'), __('Changed your mind? Send it back within 30 days.', 'easy-email-builder-lite'));
        return [
          mk('header', { text: brand.brand_name || __('Your Brand', 'easy-email-builder-lite') }),
          mk('heading', { text: __('Your order is on its way', 'easy-email-builder-lite'), fontSize: 26, align: 'left', padY: 24 }),
          mk('text', { text: __('Hi {{customer.first_name|there}}, thanks for your order #{{order.number}}! Here is a summary of what shipped.', 'easy-email-builder-lite'), fontSize: 15, align: 'left' }),
          mk('woo', {}, 'order'),
          mk('button', { text: __('Shop Now', 'easy-email-builder-lite'), link: '{{site.url}}' }),
          columns,
          footer({})
        ];
      }
    }
  ];
}
