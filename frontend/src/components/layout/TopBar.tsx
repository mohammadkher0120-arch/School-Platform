import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Bell, ChevronDown, ChevronLeft, House, LogOut, Menu as MenuIcon, Moon, Sun } from 'lucide-react';
import { roleLabel, useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { useTheme } from '../../app/theme';
import { describeError } from '../../lib/api/messages';
import { isolateLtr } from '../../lib/bidi';
import { cx } from '../../lib/cx';
import { formatDate } from '../../lib/format';
import { useBreakpoint } from '../../lib/useMediaQuery';
import type { AppNotification } from '../../lib/api/types';
import { notificationsApi } from '../../lib/api/notifications';
import { notificationIcon, notificationTarget } from '../../features/notifications/notificationMeta';
import { IconButton } from '../ui/Button';
import { Avatar, CopperDot, Skeleton } from '../ui/Display';
import { Menu } from '../ui/Menu';
import { PopoverPanel, usePopover } from '../ui/Popover';
import { useToast } from '../ui/Toast';
import { LogoTile, Wordmark } from './BrandMark';
import styles from './TopBar.module.css';

interface TopBarProps {
  onOpenNavigation: () => void;
  navigationOpen: boolean;
  navigationId: string;
}

export function TopBar({ onOpenNavigation, navigationOpen, navigationId }: TopBarProps) {
  const breakpoint = useBreakpoint();
  const { profile } = useShellData();
  const schoolName = profile?.name ?? null;
  const mobile = breakpoint === 'mobile';
  const barRef = useRef<HTMLElement>(null);

  // Publishes the bar's height so content that sticks under it (the exam timer) never slides beneath it.
  useEffect(() => {
    const bar = barRef.current;
    if (!bar || typeof ResizeObserver === 'undefined') return;
    const publish = () => document.documentElement.style.setProperty('--shell-header-height', `${Math.ceil(bar.getBoundingClientRect().height)}px`);
    publish();
    const observer = new ResizeObserver(publish);
    observer.observe(bar);
    return () => observer.disconnect();
  }, []);

  return (
    <header ref={barRef} className={styles.bar} data-print-hide>
      <div className={styles.main}>
        <div className={styles.context}>
          {mobile ? (
            <>
              <IconButton
                icon={MenuIcon}
                label="فتح القائمة"
                variant="secondary"
                onClick={onOpenNavigation}
                aria-expanded={navigationOpen}
                aria-controls={navigationId}
              />
              <Link to="/" className={styles.mobileBrand} aria-label="نَسَق — الرئيسية">
                <LogoTile size="compact" decorative />
                <Wordmark size="mobile" />
              </Link>
            </>
          ) : (
            <>
              {schoolName ? (
                <p className={styles.school}>
                  <InstituteMark logoUrl={profile?.logo_url ?? null} />
                  <span>{schoolName}</span>
                </p>
              ) : null}
            </>
          )}
        </div>
        <div className={styles.tools}>
          <NotificationsBell />
          {mobile ? null : <ThemeToggle />}
          {mobile ? null : <span className={styles.divider} aria-hidden="true" />}
          <UserMenu compact={breakpoint !== 'desktop'} />
        </div>
      </div>
      {mobile ? (
        <div className={styles.subBar}>
          {schoolName ? (
            <p className={styles.school}>
              <InstituteMark logoUrl={profile?.logo_url ?? null} />
              <span>{schoolName}</span>
            </p>
          ) : null}
        </div>
      ) : null}
    </header>
  );
}

/* ------------------------------------------------------------------ */

/** The institute's logo beside its name; the house icon when there is none or the image fails to load. */
function InstituteMark({ logoUrl }: { logoUrl: string | null }) {
  const [failed, setFailed] = useState<string | null>(null);
  if (!logoUrl || failed === logoUrl) return <House size={20} strokeWidth={1.75} aria-hidden="true" />;
  return <img src={logoUrl} alt="" className={styles.instituteLogo} onError={() => setFailed(logoUrl)} />;
}

function ThemeToggle() {
  const { theme, toggle } = useTheme();
  return <IconButton icon={theme === 'dark' ? Sun : Moon} label={theme === 'dark' ? 'الوضع الفاتح' : 'الوضع الداكن'} variant="secondary" onClick={toggle} />;
}

/* ------------------------------------------------------------------ */

function NotificationsBell() {
  const { unreadNotifications, refreshUnread } = useShellData();
  const popover = usePopover<HTMLButtonElement>({ closeOnTab: false });
  const toast = useToast();
  const [items, setItems] = useState<AppNotification[] | null>(null);
  const [failed, setFailed] = useState(false);
  const [markingAll, setMarkingAll] = useState(false);
  const hasUnread = (unreadNotifications ?? 0) > 0;

  const load = () => {
    setFailed(false);
    setItems(null);
    notificationsApi
      .page('all', null)
      .then((page) => setItems(page.data.slice(0, 5)))
      .catch(() => setFailed(true));
  };

  const navigate = useNavigate();
  const markOne = async (notification: AppNotification) => {
    const target = notificationTarget(notification);
    if (notification.read_at) {
      if (target) {
        popover.close(false);
        navigate(target);
      }
      return;
    }
    try {
      const updated = await notificationsApi.markRead(notification.id);
      setItems((current) => current?.map((item) => (item.id === notification.id ? updated : item)) ?? null);
      refreshUnread();
      if (target) {
        popover.close(false);
        navigate(target);
      }
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تحديد الإشعار كمقروء. أعد المحاولة.'));
    }
  };

  const markAll = async () => {
    setMarkingAll(true);
    try {
      await notificationsApi.markAllRead();
      setItems((current) => current?.map((item) => (item.read_at ? item : { ...item, read_at: new Date().toISOString() })) ?? null);
      refreshUnread();
      toast.show('success', 'حُدّدت جميع الإشعارات كمقروءة.');
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تحديد الإشعارات كمقروءة. أعد المحاولة.'));
    } finally {
      setMarkingAll(false);
    }
  };

  const label = hasUnread ? `الإشعارات، ${unreadNotifications} غير مقروءة` : 'الإشعارات';

  return (
    <div className={styles.anchor}>
      <IconButton
        ref={popover.triggerRef}
        icon={Bell}
        label={label}
        variant="secondary"
        aria-haspopup="dialog"
        aria-expanded={popover.open}
        aria-controls={popover.open ? popover.id : undefined}
        showTooltip={false}
        onClick={() => {
          if (popover.open) popover.close(false);
          else {
            popover.setOpen(true);
            load();
            window.setTimeout(() => popover.panelRef.current?.querySelector<HTMLElement>('button, a')?.focus({ preventScroll: true }));
          }
        }}
        badge={hasUnread ? <span className={styles.bellDot} aria-hidden="true" /> : null}
      />
      <PopoverPanel open={popover.open} panelRef={popover.panelRef} anchorRef={popover.triggerRef} id={popover.id} width="wide" align="end" role="dialog" label="الإشعارات">
        <div className={styles.popoverHeader}>
          <p className={styles.popoverHeading}>الإشعارات</p>
          {hasUnread ? (
            <button type="button" className={styles.textButton} onClick={markAll} disabled={markingAll} aria-busy={markingAll || undefined}>
              تحديد الكل كمقروء
            </button>
          ) : null}
        </div>
        {failed ? (
          <div className={styles.popoverState}>
            <p>تعذّر تحميل الإشعارات.</p>
            <button type="button" className={styles.textButton} onClick={load}>
              إعادة المحاولة
            </button>
          </div>
        ) : items === null ? (
          <div className={styles.popoverLoading} aria-hidden="true">
            {[0, 1].map((index) => (
              <div key={index} className={styles.popoverSkeleton}>
                <Skeleton width="60%" />
                <Skeleton width="85%" />
                <Skeleton width={72} />
              </div>
            ))}
          </div>
        ) : items.length === 0 ? (
          <p className={styles.popoverState}>لا توجد إشعارات بعد.</p>
        ) : (
          <ul className={styles.notificationList}>
            {items.map((item) => {
              const Icon = notificationIcon(item.type);
              const unread = !item.read_at;
              return (
                <li key={item.id}>
                  <button
                    type="button"
                    className={cx(styles.notification, unread && styles.notificationUnread)}
                    onClick={() => markOne(item)}
                    aria-label={`${item.title}. ${item.body}${unread ? '. غير مقروء، اضغط للفتح والتحديد كمقروء' : ''}`}
                  >
                    <span className={styles.notificationMarker}>{unread ? <CopperDot label="غير مقروء" /> : null}</span>
                    <Icon size={20} strokeWidth={1.75} aria-hidden="true" className={styles.notificationIcon} />
                    <span className={styles.notificationText}>
                      <span className={styles.notificationTitle}>{item.title}</span>
                      <span className={styles.notificationBody}>{isolateLtr(item.body)}</span>
                      <span className={cx(styles.notificationDate, 'ltr')}>{formatDate(item.created_at)}</span>
                    </span>
                  </button>
                </li>
              );
            })}
          </ul>
        )}
        <Link to="/notifications" className={styles.popoverFooter} onClick={() => popover.close(false)}>
          <span>عرض جميع الإشعارات</span>
          <ChevronLeft size={16} strokeWidth={1.75} aria-hidden="true" />
        </Link>
      </PopoverPanel>
    </div>
  );
}

/* ------------------------------------------------------------------ */

function UserMenu({ compact }: { compact: boolean }) {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  if (!user) return null;
  const role = roleLabel(user.roles);

  return (
    <Menu
      label="قائمة المستخدم"
      align="end"
      header={
        <div className={styles.userHeader}>
          <Avatar name={user.name} />
          <span className={styles.userText}>
            <span className={styles.userName}>{user.name}</span>
            <span className={styles.userRole}>{role}</span>
          </span>
        </div>
      }
      items={[
        {
          key: 'logout',
          label: 'تسجيل الخروج',
          icon: LogOut,
          onSelect: () => {
            logout()
              .then(() => navigate('/login', { replace: true }))
              .catch((error: unknown) => toast.show('error', describeError(error, 'تعذّر تسجيل الخروج. أعد المحاولة.')));
          },
        },
      ]}
      trigger={(props) => (
        <button type="button" className={styles.userTrigger} {...props} aria-label={`قائمة المستخدم: ${user.name}`}>
          <Avatar name={user.name} />
          {compact ? null : (
            <span className={styles.userText}>
              <span className={styles.userName}>{user.name}</span>
              <span className={styles.userRole}>{role}</span>
            </span>
          )}
          {compact ? null : <ChevronDown size={16} strokeWidth={1.75} aria-hidden="true" className={styles.chevron} />}
        </button>
      )}
    />
  );
}
