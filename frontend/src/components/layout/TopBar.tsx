import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Bell, Check, ChevronDown, ChevronLeft, House, LogOut, Menu as MenuIcon, Moon, Sun } from 'lucide-react';
import { roleLabel, useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { useTheme } from '../../app/theme';
import { describeError } from '../../lib/api/messages';
import { cx } from '../../lib/cx';
import { formatDate } from '../../lib/format';
import { useBreakpoint } from '../../lib/useMediaQuery';
import type { AppNotification } from '../../lib/api/types';
import { fetchNotifications, markAllNotificationsRead, markNotificationRead, notificationIcon } from '../../features/notifications/api';
import { IconButton } from '../ui/Button';
import { Avatar, CopperDot, Skeleton } from '../ui/Display';
import { Menu } from '../ui/Menu';
import { focusFirstItem, handleMenuKeys, PopoverPanel, usePopover } from '../ui/Popover';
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
  const { schoolName } = useShellData();
  const mobile = breakpoint === 'mobile';

  return (
    <header className={styles.bar}>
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
                  <House size={20} strokeWidth={1.75} aria-hidden="true" />
                  <span>{schoolName}</span>
                </p>
              ) : null}
              {schoolName ? <span className={styles.divider} aria-hidden="true" /> : null}
              <AcademicSelector compact={breakpoint === 'tablet'} />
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
              <House size={20} strokeWidth={1.75} aria-hidden="true" />
              <span>{schoolName}</span>
            </p>
          ) : null}
          <AcademicSelector compact={false} plain />
        </div>
      ) : null}
    </header>
  );
}

/* ------------------------------------------------------------------ */

function ThemeToggle() {
  const { theme, toggle } = useTheme();
  return <IconButton icon={theme === 'dark' ? Sun : Moon} label={theme === 'dark' ? 'الوضع الفاتح' : 'الوضع الداكن'} variant="secondary" onClick={toggle} />;
}

/* ------------------------------------------------------------------ */

function AcademicSelector({ compact, plain = false }: { compact: boolean; plain?: boolean }) {
  const { calendar, calendarStatus, currentYearName, selection, select } = useShellData();
  const popover = usePopover<HTMLButtonElement>();

  if (calendarStatus === 'unavailable') {
    if (!currentYearName) return null;
    return (
      <p className={cx(styles.selector, styles.selectorStatic, plain && styles.selectorPlain)}>
        <CopperDot label="السنة الدراسية الحالية" />
        <span className={cx(styles.selectorYear, 'ltr')}>{currentYearName}</span>
      </p>
    );
  }
  if (calendarStatus === 'loading') {
    return (
      <span className={cx(styles.selector, styles.selectorStatic, plain && styles.selectorPlain)} aria-hidden="true">
        <Skeleton width={140} height={12} />
      </span>
    );
  }
  if (calendarStatus === 'error' || calendar.length === 0) return null;

  const entry = calendar.find(({ year }) => year.id === selection?.yearId) ?? calendar[0]!;
  const term = entry.terms.find((item) => item.id === selection?.termId) ?? null;
  const isCurrent = entry.year.is_current && (term ? term.is_current : true);
  const summary = `${entry.year.name}${term ? ` — ${term.name_ar}` : ''}`;

  return (
    <div className={styles.anchor}>
      <button
        ref={popover.triggerRef}
        type="button"
        className={cx(styles.selector, plain && styles.selectorPlain)}
        aria-haspopup="listbox"
        aria-expanded={popover.open}
        aria-controls={popover.open ? popover.id : undefined}
        aria-label={`السنة الدراسية والفصل: ${summary}${isCurrent ? ' (الحالي)' : ''}`}
        onClick={() => {
          if (popover.open) popover.close(false);
          else {
            popover.setOpen(true);
            focusFirstItem(popover.panelRef);
          }
        }}
      >
        {isCurrent ? <CopperDot label="الحالي" /> : null}
        <span className={cx(styles.selectorYear, 'ltr')}>{entry.year.name}</span>
        {term && !compact ? (
          <>
            {plain ? <span aria-hidden="true">·</span> : null}
            <span className={styles.selectorTerm}>{term.name_ar}</span>
          </>
        ) : null}
        <ChevronDown size={16} strokeWidth={1.75} aria-hidden="true" className={styles.chevron} />
      </button>
      <PopoverPanel
        open={popover.open}
        panelRef={popover.panelRef} anchorRef={popover.triggerRef}
        id={popover.id}
        width="wide"
        label="السنة الدراسية والفصل"
        onKeyDown={(event) => handleMenuKeys(event, popover.panelRef.current)}
      >
        <p className={styles.popoverTitle}>السنة الدراسية والفصل</p>
        <div role="listbox" aria-label="السنة الدراسية والفصل">
          {calendar.map(({ year, terms }) => (
            <div key={year.id} role="group" aria-label={year.name} className={styles.yearGroup}>
              <p className={cx(styles.yearLabel, 'ltr')} aria-hidden="true">
                {year.name}
              </p>
              {(terms.length > 0 ? terms : [null]).map((item) => {
                const selected = selection?.yearId === year.id && (item ? selection.termId === item.id : selection.termId === null);
                const current = year.is_current && (item ? item.is_current : true);
                const label = item ? item.name_ar : year.name;
                return (
                  <button
                    key={item?.id ?? `year-${year.id}`}
                    type="button"
                    role="option"
                    aria-selected={selected}
                    data-menu-item
                    className={cx(styles.option, selected && styles.optionSelected)}
                    onClick={() => {
                      select({ yearId: year.id, termId: item?.id ?? null });
                      popover.close();
                    }}
                  >
                    <span className={styles.optionMarker}>{current ? <CopperDot label="الحالي" /> : null}</span>
                    <span className={styles.optionText}>
                      <span>{label}</span>
                      {current ? <span className={styles.optionHint}>{item ? 'الفصل الحالي' : 'السنة الحالية'}</span> : null}
                    </span>
                    {selected ? <Check size={16} strokeWidth={1.75} aria-hidden="true" /> : null}
                  </button>
                );
              })}
            </div>
          ))}
        </div>
      </PopoverPanel>
    </div>
  );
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
    fetchNotifications('all', null)
      .then((page) => setItems(page.data.slice(0, 5)))
      .catch(() => setFailed(true));
  };

  const markOne = async (notification: AppNotification) => {
    if (notification.read_at) return;
    try {
      const response = await markNotificationRead(notification.id);
      setItems((current) => current?.map((item) => (item.id === notification.id ? response.data : item)) ?? null);
      refreshUnread();
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تحديد الإشعار كمقروء. أعد المحاولة.'));
    }
  };

  const markAll = async () => {
    setMarkingAll(true);
    try {
      await markAllNotificationsRead();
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
              const Icon = notificationIcon(item.kind);
              const unread = !item.read_at;
              return (
                <li key={item.id}>
                  <button
                    type="button"
                    className={cx(styles.notification, unread && styles.notificationUnread)}
                    onClick={() => markOne(item)}
                    aria-label={`${item.title}. ${item.body}${unread ? '. غير مقروء، اضغط للتحديد كمقروء' : ''}`}
                  >
                    <span className={styles.notificationMarker}>{unread ? <CopperDot label="غير مقروء" /> : null}</span>
                    <Icon size={20} strokeWidth={1.75} aria-hidden="true" className={styles.notificationIcon} />
                    <span className={styles.notificationText}>
                      <span className={styles.notificationTitle}>{item.title}</span>
                      <span className={styles.notificationBody}>{item.body}</span>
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
